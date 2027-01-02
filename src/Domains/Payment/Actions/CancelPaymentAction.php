<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CancelsPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\OperationResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\OperationStatus;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CancelPaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentResult;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCancelRequestedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCancelRequestingActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCancelRequestingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Exceptions\PaymentOutcomeUnknownException;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Void a payment before any of it is captured (AC 29).
 *
 * 1. The gateway must offer `CancelsPayments`, else
 *    `operation_not_supported` (422) before anything is written.
 * 2. One transaction, locking the customer then the payment: the payment
 *    must be in `requires_payment_method`, `requires_action`,
 *    `requires_capture` with nothing captured or being captured, or
 *    `processing` where the gateway `cancelsProcessing` (else refused under
 *    `payment`). The reason is kept as its `cancellation_reason`.
 * 3. A payment the gateway never saw (no gateway reference yet) is
 *    canceled at once. Otherwise, after commit,
 *    `CancelsPayments::cancel()` with the idempotency key
 *    `{public_id}:cancel`: `succeeded` records `canceled` through
 *    `RecordPaymentResultAction` (claims released, `Payable::cancel()`);
 *    `pending` leaves the payment as it is until the gateway's webhook
 *    records `PaymentResult::canceled($payment->cancellation_reason)`;
 *    `failed` is refused under `payment`; `unknown` or a throwable after
 *    sending is reported and leaves the payment as it is. Nothing sent
 *    (`GatewayUnavailableException`) is rethrown (503). A void that did
 *    not happen clears the cancellation reason again.
 *
 * Its finished event is `PaymentCancelRequested`: the void was asked for.
 * `PaymentCanceled` follows once the payment is canceled.
 */
final class CancelPaymentAction extends Action
{
    public function __construct(
        private readonly GatewayManager $gateways,
        private readonly RecordPaymentResultAction $recordResult,
    ) {}

    protected function handle(PaymentModel $payment, CancelPaymentData $data): PaymentModel
    {
        $announced = [PaymentSnapshot::of($payment), $data->reason];

        PaymentCancelRequestingActionEvent::dispatch(...$announced);

        try {
            $before = $payment->status;
            $payment = $this->perform($payment, $data);
        } catch (Throwable $exception) {
            PaymentCancelRequestingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        PaymentCancelRequestedActionEvent::dispatch(PaymentSnapshot::of($payment, $before));

        return $payment;
    }

    private function perform(PaymentModel $payment, CancelPaymentData $data): PaymentModel
    {
        $gateway = $this->gateways->gateway($payment->gateway);
        $canceler = $this->gateways->capability(CancelsPayments::class, $gateway);

        $reference = Tables::db()->transaction(function () use ($payment, $data, $gateway): ?string {
            if ($payment->customer_id !== null) {
                CustomerModel::query()->whereKey($payment->customer_id)->lockForUpdate()->first();
            }

            $locked = PaymentModel::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            $this->assertCancelable($locked, $gateway);

            $locked->cancellation_reason = $data->reason;
            $locked->save();

            if ($locked->reference === null) {
                $this->recordResult->execute($locked, PaymentResult::canceled($data->reason));
            }

            $payment->setRawAttributes($locked->getAttributes(), true);

            return $locked->reference;
        });

        if ($reference === null) {
            return $payment->load('lines');
        }

        try {
            $result = $canceler->cancel($reference, $payment->public_id.':cancel');
        } catch (GatewayUnavailableException $exception) {
            $this->forgetReason($payment);

            throw $exception;
        } catch (Throwable $exception) {
            $result = OperationResult::unknown(class_basename($exception));
        }

        if ($result->status === OperationStatus::Failed) {
            $this->forgetReason($payment);

            throw ValidationException::withMessages(['payment' => 'The gateway refused to cancel the payment.']);
        }

        if ($result->status === OperationStatus::Unknown) {
            report(PaymentOutcomeUnknownException::for($payment->public_id, 'cancel', $result->failureCode));
        }

        if ($result->status === OperationStatus::Succeeded) {
            $this->recordResult->execute($payment, PaymentResult::canceled($data->reason));
        }

        return $payment->load('lines');
    }

    private function assertCancelable(PaymentModel $payment, Gateway $gateway): void
    {
        $cancelable = match ($payment->status) {
            PaymentStatus::RequiresPaymentMethod, PaymentStatus::RequiresAction => true,
            PaymentStatus::RequiresCapture => $payment->amount_captured_minor === 0
                && ! CaptureModel::query()->where('payment_id', $payment->id)->whereIn('status', [CaptureStatus::Pending, CaptureStatus::Unknown])->exists(),
            PaymentStatus::Processing => $gateway->capabilities()->cancelsProcessing,
            default => false,
        };

        if (! $cancelable) {
            throw ValidationException::withMessages(['payment' => 'The payment can no longer be canceled.']);
        }
    }

    /**
     * The void did not happen: the payment keeps no cancellation reason.
     */
    private function forgetReason(PaymentModel $payment): void
    {
        Tables::db()->transaction(function () use ($payment): void {
            $locked = PaymentModel::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PaymentStatus::Canceled) {
                $locked->cancellation_reason = null;
                $locked->save();
            }

            $payment->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
