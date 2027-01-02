<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\ConfirmRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\NextAction;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\GatewayOutcome;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\Fingerprint;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ConfirmPaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentResult;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentConfirmedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentConfirmingActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentConfirmingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Exceptions\PaymentOutcomeUnknownException;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Continue a payment after its next action (AC 23): under lock, a payment
 * in `requires_action` moves to `processing` (any other status fails under
 * `payment`), then, after commit, `Gateway::confirm()` gets the client SDK's
 * result with the idempotency key `{public_id}:confirm:` plus the start of
 * the payload's SHA-256 (64 characters in all), and the answer is recorded.
 *
 * Nothing sent (`GatewayUnavailableException`, `not_sent`) puts the payment
 * back in `requires_action` with its next action and throws
 * `GatewayUnavailableException` (503): the client may confirm again. A
 * failure after sending makes it `unknown`, reported with the public id
 * only.
 */
final class ConfirmPaymentAction extends Action
{
    public function __construct(
        private readonly GatewayManager $gateways,
        private readonly RecordPaymentResultAction $recordResult,
    ) {}

    protected function handle(PaymentModel $payment, ConfirmPaymentData $data): PaymentModel
    {
        $announced = [PaymentSnapshot::of($payment)];

        PaymentConfirmingActionEvent::dispatch(...$announced);

        try {
            $payment = $this->perform($payment, $data);
        } catch (Throwable $exception) {
            PaymentConfirmingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        PaymentConfirmedActionEvent::dispatch(PaymentSnapshot::of($payment));

        return $payment;
    }

    private function perform(PaymentModel $payment, ConfirmPaymentData $data): PaymentModel
    {
        $nextAction = Tables::db()->transaction(function () use ($payment): NextAction {
            $locked = PaymentModel::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PaymentStatus::RequiresAction) {
                throw ValidationException::withMessages(['payment' => 'The payment is not waiting for an action.']);
            }

            $nextAction = NextAction::fromArray($locked->next_action ?? []);

            $this->recordResult->execute($payment, PaymentResult::processing());

            return $nextAction;
        });

        $gateway = $this->gateways->gateway($payment->gateway);
        $request = new ConfirmRequest($payment->merchant_reference, $data->payload, $payment->reference);

        try {
            $result = $gateway->confirm($request, self::idempotencyKey($payment, $data->payload));
        } catch (GatewayUnavailableException $exception) {
            $this->recordResult->execute($payment, PaymentResult::requiresAction($nextAction));

            throw $exception;
        } catch (Throwable $exception) {
            report(PaymentOutcomeUnknownException::for($payment->public_id, 'confirm', class_basename($exception)));
            $result = GatewayResult::unknown('exception');
        }

        if ($result->outcome === GatewayOutcome::NotSent) {
            $this->recordResult->execute($payment, PaymentResult::requiresAction($nextAction));

            throw GatewayUnavailableException::notSent($gateway->name());
        }

        $this->recordResult->execute($payment, $result);

        return $payment->load('lines');
    }

    /**
     * `{public_id}:confirm:` and the start of the payload's SHA-256, at most
     * 64 characters (Adyen's limit): the same payload confirms once.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function idempotencyKey(PaymentModel $payment, array $payload): string
    {
        $prefix = $payment->public_id.':confirm:';

        return $prefix.substr(hash('sha256', Fingerprint::canonical($payload)), 0, max(16, 64 - strlen($prefix)));
    }
}
