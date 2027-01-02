<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CapturesPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Idempotency\Services\IdempotencyContext;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CapturePaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CaptureResult;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentResult;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Origin;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCapturedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCapturingActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCapturingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Exceptions\PaymentOutcomeUnknownException;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Services\PaymentReservations;
use RefactorCircus\BoxOffice\Domains\Payment\Support\GatewayAmounts;
use RefactorCircus\BoxOffice\Domains\Payment\Support\Remaining;
use RefactorCircus\BoxOffice\Exceptions\CurrencyMismatchException;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Capture an authorised payment, fully or in part (AC 28).
 *
 * 1. A capture already made with the request key is returned as it is.
 * 2. The gateway must offer `CapturesPayments`, else
 *    `operation_not_supported` (422) before anything is written.
 * 3. One transaction, locking the customer then the payment: the payment
 *    must be in `requires_capture` (else refused under `payment`); the
 *    amount (default: everything still capturable, less captures in
 *    flight) must be in the payment's currency (`currency_mismatch`) and
 *    no more than that (refused under `amount`), whole when the gateway
 *    takes no partial captures, and a gateway without multiple captures
 *    takes one capture at a time, always final. The capture is inserted
 *    `pending` with its public id, the request key, `origin: package` and
 *    the actor.
 * 4. After commit: `CapturesPayments::capture()` with the payment's gateway
 *    reference and the capture's public id as idempotency key. Nothing
 *    sent (`GatewayUnavailableException`) fails the capture with
 *    `gateway_unavailable` and rethrows (503); any other throwable makes
 *    it `unknown`, reported with the public id only.
 * 5. The answer goes through `RecordCaptureResultAction`.
 */
final class CapturePaymentAction extends Action
{
    public function __construct(
        private readonly GatewayManager $gateways,
        private readonly RecordCaptureResultAction $recordCapture,
        private readonly PaymentReservations $reservations,
        private readonly IdempotencyContext $idempotency,
    ) {}

    protected function handle(PaymentModel $payment, CapturePaymentData $data, ?Model $actor = null, ?string $requestKey = null): CaptureModel
    {
        $announced = [PaymentSnapshot::of($payment), self::requested($payment, $data), $data->final];

        PaymentCapturingActionEvent::dispatch(...$announced);

        try {
            $before = $payment->status;
            $capture = $this->perform($payment, $data, $actor, $requestKey ?? $this->idempotency->requestKey());
        } catch (Throwable $exception) {
            PaymentCapturingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        PaymentCapturedActionEvent::dispatch(PaymentSnapshot::of($payment, $before), $capture);

        return $capture;
    }

    private function perform(PaymentModel $payment, CapturePaymentData $data, ?Model $actor, string $requestKey): CaptureModel
    {
        $existing = CaptureModel::query()->where('request_key', $requestKey)->first();

        if ($existing instanceof CaptureModel) {
            return $existing->load('payment');
        }

        $gateway = $this->gateways->gateway($payment->gateway);
        $capturer = $this->gateways->capability(CapturesPayments::class, $gateway);

        try {
            [$capture, $gatewayAmount, $reference] = Tables::db()->transaction(fn (): array => $this->reserve($payment, $data, $gateway, $actor, $requestKey));
        } catch (UniqueConstraintViolationException $exception) {
            // The same request, sent twice at once: the other one made it.
            return CaptureModel::query()->where('request_key', $requestKey)->first()?->load('payment') ?? throw $exception;
        }

        $this->idempotency->recordResource('capture', $capture->public_id);

        try {
            $result = CaptureResult::fromOperation($capturer->capture($reference, $gatewayAmount, $capture->final, $capture->public_id));
        } catch (GatewayUnavailableException $exception) {
            $this->recordCapture->execute($payment, CaptureResult::failed(PaymentResult::GATEWAY_UNAVAILABLE), $capture);

            throw $exception;
        } catch (Throwable $exception) {
            report(PaymentOutcomeUnknownException::for($payment->public_id, 'capture', class_basename($exception)));
            $result = CaptureResult::unknown('exception');
        }

        $this->recordCapture->execute($payment, $result, $capture);

        return $capture->load('payment');
    }

    /**
     * Check the capture against the locked payment and insert it.
     *
     * @return array{0: CaptureModel, 1: Money, 2: string}
     */
    private function reserve(PaymentModel $payment, CapturePaymentData $data, Gateway $gateway, ?Model $actor, string $requestKey): array
    {
        if ($payment->customer_id !== null) {
            CustomerModel::query()->whereKey($payment->customer_id)->lockForUpdate()->first();
        }

        $locked = PaymentModel::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== PaymentStatus::RequiresCapture || $locked->reference === null) {
            throw ValidationException::withMessages(['payment' => 'Only an authorised payment waiting for capture can be captured.']);
        }

        $capabilities = $gateway->capabilities();
        $inFlight = CaptureModel::query()->where('payment_id', $locked->id)->whereIn('status', [CaptureStatus::Pending, CaptureStatus::Unknown])->exists();

        if ($inFlight && ! $capabilities->multipleCaptures) {
            throw ValidationException::withMessages(['payment' => 'A capture of this payment is already in progress.']);
        }

        $available = Remaining::capturable($locked);
        $amount = self::requested($locked, $data) ?? $available;

        if (! $amount->isPositive() || $amount->greaterThan($available)) {
            throw ValidationException::withMessages(['amount' => sprintf('At most %d (minor units of %s) can be captured.', $available->minor, $available->currencyCode())]);
        }

        if (! $capabilities->partialCaptures && ! $amount->equals($locked->money('amount_capturable_minor'))) {
            throw ValidationException::withMessages(['amount' => 'This gateway captures only the whole authorised amount.']);
        }

        $gatewayAmount = GatewayAmounts::toGateway($amount, $gateway, 'amount');

        $capture = CaptureModel::query()->create([
            'request_key' => $requestKey,
            'origin' => Origin::Package,
            'payment_id' => $locked->id,
            'amount_minor' => $amount->minor,
            'currency' => $locked->currency,
            'final' => $data->final || ! $capabilities->multipleCaptures,
            'status' => CaptureStatus::Pending,
            ...$this->reservations->actor($actor),
        ]);

        return [$capture, $gatewayAmount, $locked->reference];
    }

    /**
     * The amount asked for, in the payment's currency, or null for
     * everything capturable.
     *
     * @throws CurrencyMismatchException
     */
    private static function requested(PaymentModel $payment, CapturePaymentData $data): ?Money
    {
        if ($data->amount === null) {
            return null;
        }

        if ($data->amount->currencyCode() !== $payment->currency) {
            throw CurrencyMismatchException::between($payment->currency, $data->amount->currencyCode());
        }

        return Money::of($data->amount->value, $payment->currency());
    }
}
