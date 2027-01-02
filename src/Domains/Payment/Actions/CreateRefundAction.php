<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RefundsPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Idempotency\Services\IdempotencyContext;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CreateRefundData;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentResult;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Data\RefundResult;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Origin;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\RefundStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Events\RefundCreatedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\RefundCreatingActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\RefundCreatingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Exceptions\PaymentOutcomeUnknownException;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Domains\Payment\Services\PaymentReservations;
use RefactorCircus\BoxOffice\Domains\Payment\Support\GatewayAmounts;
use RefactorCircus\BoxOffice\Domains\Payment\Support\Remaining;
use RefactorCircus\BoxOffice\Exceptions\CurrencyMismatchException;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Refund a payment's captured funds, fully or in part (AC 30).
 *
 * 1. A refund already made with the request key is returned as it is.
 * 2. The gateway must offer `RefundsPayments`, else
 *    `operation_not_supported` (422) before anything is written.
 * 3. One transaction, locking the customer then the payment: the payment
 *    must hold captured funds (else refused under `payment`); the amount
 *    (default: everything refundable) must be in the payment's currency
 *    (`currency_mismatch`) and, with the refunds still pending or unknown,
 *    never more than `amount_captured_minor - amount_refunded_minor`
 *    (refused under `amount`); a gateway without partial refunds refunds
 *    only the whole captured amount, once. The refund is inserted
 *    `pending` with its public id, the request key, `origin: package`,
 *    the reason, metadata and the actor.
 * 4. After commit: `RefundsPayments::refund()` with the payment's gateway
 *    reference and the refund's public id as idempotency key. Nothing sent
 *    (`GatewayUnavailableException`) fails the refund with
 *    `gateway_unavailable` and rethrows (503); any other throwable makes
 *    it `unknown`, reported with the payment's public id only.
 * 5. The answer goes through `RecordRefundResultAction`.
 */
final class CreateRefundAction extends Action
{
    public function __construct(
        private readonly GatewayManager $gateways,
        private readonly RecordRefundResultAction $recordRefund,
        private readonly PaymentReservations $reservations,
        private readonly IdempotencyContext $idempotency,
    ) {}

    protected function handle(PaymentModel $payment, CreateRefundData $data, ?Model $actor = null, ?string $requestKey = null): RefundModel
    {
        $announced = [PaymentSnapshot::of($payment), self::requested($payment, $data), $data->reason];

        RefundCreatingActionEvent::dispatch(...$announced);

        try {
            $refund = $this->perform($payment, $data, $actor, $requestKey ?? $this->idempotency->requestKey());
        } catch (Throwable $exception) {
            RefundCreatingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        RefundCreatedActionEvent::dispatch($refund);

        return $refund;
    }

    private function perform(PaymentModel $payment, CreateRefundData $data, ?Model $actor, string $requestKey): RefundModel
    {
        $existing = RefundModel::query()->where('request_key', $requestKey)->first();

        if ($existing instanceof RefundModel) {
            return $existing->load('payment');
        }

        $gateway = $this->gateways->gateway($payment->gateway);
        $refunder = $this->gateways->capability(RefundsPayments::class, $gateway);

        try {
            [$refund, $gatewayAmount, $reference] = Tables::db()->transaction(fn (): array => $this->reserve($payment, $data, $gateway, $actor, $requestKey));
        } catch (UniqueConstraintViolationException $exception) {
            // The same request, sent twice at once: the other one made it.
            return RefundModel::query()->where('request_key', $requestKey)->first()?->load('payment') ?? throw $exception;
        }

        $this->idempotency->recordResource('refund', $refund->public_id);

        try {
            $result = RefundResult::fromOperation($refunder->refund($reference, $gatewayAmount, $data->reason?->value, $refund->public_id));
        } catch (GatewayUnavailableException $exception) {
            $this->recordRefund->execute($payment, RefundResult::failed(PaymentResult::GATEWAY_UNAVAILABLE), $refund);

            throw $exception;
        } catch (Throwable $exception) {
            report(PaymentOutcomeUnknownException::for($payment->public_id, 'refund', class_basename($exception)));
            $result = RefundResult::unknown('exception');
        }

        $this->recordRefund->execute($payment, $result, $refund);

        return $refund->load('payment');
    }

    /**
     * Check the refund against the locked payment and insert it.
     *
     * @return array{0: RefundModel, 1: Money, 2: string}
     */
    private function reserve(PaymentModel $payment, CreateRefundData $data, Gateway $gateway, ?Model $actor, string $requestKey): array
    {
        if ($payment->customer_id !== null) {
            CustomerModel::query()->whereKey($payment->customer_id)->lockForUpdate()->first();
        }

        $locked = PaymentModel::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

        if ($locked->amount_captured_minor <= 0 || $locked->reference === null) {
            throw ValidationException::withMessages(['payment' => 'Only a payment with captured funds can be refunded.']);
        }

        $available = Remaining::refundable($locked);
        $amount = self::requested($locked, $data) ?? $available;

        if (! $amount->isPositive() || $amount->greaterThan($available)) {
            throw ValidationException::withMessages(['amount' => sprintf('At most %d (minor units of %s) can be refunded.', $available->minor, $available->currencyCode())]);
        }

        if (! $gateway->capabilities()->partialRefunds && ! $amount->equals($locked->money('amount_captured_minor'))) {
            throw ValidationException::withMessages(['amount' => 'This gateway refunds only the whole captured amount.']);
        }

        $gatewayAmount = GatewayAmounts::toGateway($amount, $gateway, 'amount');

        $refund = RefundModel::query()->create([
            'request_key' => $requestKey,
            'origin' => Origin::Package,
            'payment_id' => $locked->id,
            'amount_minor' => $amount->minor,
            'currency' => $locked->currency,
            'reason' => $data->reason?->value,
            'status' => RefundStatus::Pending,
            'metadata' => $data->metadata,
            ...$this->reservations->actor($actor),
        ]);

        return [$refund, $gatewayAmount, $locked->reference];
    }

    /**
     * The amount asked for, in the payment's currency, or null for
     * everything refundable.
     *
     * @throws CurrencyMismatchException
     */
    private static function requested(PaymentModel $payment, CreateRefundData $data): ?Money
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
