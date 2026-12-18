<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use Closure;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\FollowUp\Services\FollowUps;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RefusalMessages;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Method\Actions\RecordConsentAction;
use RefactorCircus\BoxOffice\Domains\Method\Actions\SaveMethodAction;
use RefactorCircus\BoxOffice\Domains\Method\Data\RecordConsentData;
use RefactorCircus\BoxOffice\Domains\Method\Data\SaveMethodData;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payable\Services\PayableRegistry;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentResult;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ReceiptData;
use RefactorCircus\BoxOffice\Domains\Payment\Data\RecordedPaymentResult;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\ResultOutcome;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\SetupFutureUsage;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCanceledActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentRequiresActionActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentRequiresCaptureActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentResultRecordedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentResultRecordingActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentSucceededActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Models\ClaimModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\BoxOffice\Support\Transactions;
use RefactorCircus\Keystone\Actions\Action;

/**
 * The only writer of a payment's `status` (AC 22). The synchronous answer,
 * a confirmation, a webhook, a status lookup and a recovery all record
 * through it.
 *
 * Under the locks of the payer's customer row and the payment, it:
 *
 * - ignores a result about another gateway payment (its reference or
 *   merchant reference differs): `reference_mismatch`;
 * - treats the payment's own status again as a repeat (filling in a
 *   missing reference or a newer next action): `repeated`;
 * - refuses a move `PaymentStatus::canTransitionTo()` does not allow:
 *   `out_of_order`, nothing changes;
 * - otherwise moves the payment and its amounts. The first time the payment
 *   is secured (`requires_capture`, or `succeeded` directly) it saves the
 *   method when `setup_future_usage` asked and the gateway returned a
 *   usable token, records the consent, calls `Payable::secured()` and
 *   schedules the follow-ups. `requires_capture` to `succeeded` calls
 *   `Payable::captured()`. `failed` and `canceled` release the claims and
 *   call `Payable::fail()` or `Payable::cancel()`.
 *
 * Its transaction nests as a savepoint inside a caller's (a webhook job's,
 * a recovery's). The outcome event (`PaymentSucceeded`, `PaymentFailed`,
 * `PaymentRequiresCapture`, `PaymentRequiresAction`, `PaymentCanceled`)
 * dispatches once the outermost transaction commits; a listener that
 * throws is reported and does not undo the transition.
 */
final class RecordPaymentResultAction extends Action
{
    public function __construct(
        private readonly PayableRegistry $payables,
        private readonly SaveMethodAction $saveMethod,
        private readonly RecordConsentAction $recordConsent,
        private readonly FollowUps $followUps,
        private readonly RefusalMessages $refusals,
    ) {}

    protected function handle(PaymentModel $payment, GatewayResult|PaymentResult $result): RecordedPaymentResult
    {
        $result = $result instanceof GatewayResult ? PaymentResult::fromGateway($result, $payment->capture_method) : $result;

        PaymentResultRecordingActionEvent::dispatch(PaymentSnapshot::of($payment), $result->status);

        $recorded = $this->perform($payment, $result);

        PaymentResultRecordedActionEvent::dispatch(PaymentSnapshot::of($recorded->payment, $recorded->previous), $recorded->outcome);

        return $recorded;
    }

    private function perform(PaymentModel $payment, PaymentResult $result): RecordedPaymentResult
    {
        /** @var Closure(): void|null $announce */
        $announce = null;

        $recorded = Tables::db()->transaction(function () use ($payment, $result, &$announce): RecordedPaymentResult {
            if ($payment->customer_id !== null) {
                CustomerModel::query()->whereKey($payment->customer_id)->lockForUpdate()->first();
            }

            $locked = PaymentModel::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $before = $locked->status;

            if ($this->mismatches($locked, $result)) {
                return new RecordedPaymentResult($locked, ResultOutcome::ReferenceMismatch, $before);
            }

            if ($result->status === $before) {
                $this->repeat($locked, $result);

                return new RecordedPaymentResult($locked, ResultOutcome::Repeated, $before);
            }

            if (! $before->canTransitionTo($result->status)) {
                return new RecordedPaymentResult($locked, ResultOutcome::OutOfOrder, $before);
            }

            $this->apply($locked, $result, $before);
            $announce = $this->announcement($locked, $before);

            return new RecordedPaymentResult($locked, ResultOutcome::Applied, $before);
        });

        if ($announce !== null) {
            Transactions::afterCommit(static function () use ($announce): void {
                rescue($announce);
            });
        }

        // The caller's model sees what was recorded.
        $payment->setRawAttributes($recorded->payment->getAttributes(), true);

        return $recorded;
    }

    /**
     * Whether the result is about another gateway payment.
     */
    private function mismatches(PaymentModel $payment, PaymentResult $result): bool
    {
        if ($result->merchantReference !== null && $result->merchantReference !== $payment->merchant_reference) {
            return true;
        }

        return $result->reference !== null && $payment->reference !== null && $result->reference !== $payment->reference;
    }

    /**
     * The same status again: fill in what the payment lacks.
     */
    private function repeat(PaymentModel $payment, PaymentResult $result): void
    {
        $payment->reference ??= $result->reference;

        if ($result->status === PaymentStatus::RequiresAction && $result->nextAction !== null) {
            $payment->next_action = $result->nextAction->toArray();
        }

        if ($payment->isDirty()) {
            $payment->save();
        }
    }

    private function apply(PaymentModel $payment, PaymentResult $result, PaymentStatus $before): void
    {
        $status = $result->status;
        $now = Carbon::now();

        $payment->status = $status;
        $payment->reference ??= $result->reference;
        $payment->next_action = $status === PaymentStatus::RequiresAction ? $result->nextAction?->toArray() : null;

        if ($result->method !== null) {
            $payment->method_type ??= $result->method->type;
            $payment->method_summary = array_intersect_key($result->method->toArray(), array_flip(['type', 'brand', 'last_four', 'expiry_month', 'expiry_year', 'funding', 'network_token']));
        }

        match ($status) {
            PaymentStatus::RequiresCapture => $payment->amount_capturable_minor = $payment->amount_minor,
            PaymentStatus::Succeeded => $this->succeed($payment, $before, $now),
            PaymentStatus::Failed => $this->fail($payment, $result, $now),
            PaymentStatus::Canceled => $this->cancel($payment, $result, $now),
            default => null,
        };

        $payment->save();

        if (! $before->isSecured() && $status->isSecured()) {
            $this->secure($payment, $result);
        }

        $payable = $this->payables->get($payment->payable_type);

        if ($before === PaymentStatus::RequiresCapture && $status === PaymentStatus::Succeeded) {
            $payable->captured($payment);
        }

        if ($status === PaymentStatus::Failed || $status === PaymentStatus::Canceled) {
            ClaimModel::query()->where('payment_id', $payment->id)->delete();

            $status === PaymentStatus::Failed ? $payable->fail($payment) : $payable->cancel($payment);
        }
    }

    private function succeed(PaymentModel $payment, PaymentStatus $before, Carbon $now): void
    {
        // A manual capture adds to amount_captured_minor itself.
        if ($before !== PaymentStatus::RequiresCapture) {
            $payment->amount_captured_minor = $payment->amount_minor;
        }

        $payment->amount_capturable_minor = 0;
        $payment->succeeded_at = $now;
    }

    private function fail(PaymentModel $payment, PaymentResult $result, Carbon $now): void
    {
        $payment->failure_code = $result->failureCode ?? 'refused';
        $payment->failure_message = $result->failureMessage ?? $this->refusals->message($result->failureCode);
        $payment->amount_capturable_minor = 0;
        $payment->failed_at = $now;
    }

    private function cancel(PaymentModel $payment, PaymentResult $result, Carbon $now): void
    {
        $payment->cancellation_reason = $result->cancellationReason;
        $payment->amount_capturable_minor = 0;
        $payment->canceled_at = $now;
    }

    /**
     * The payment is secured for the first time: save the method if asked,
     * record the consent, tell the payable, schedule the follow-ups.
     */
    private function secure(PaymentModel $payment, PaymentResult $result): void
    {
        $method = $this->saveMethod($payment, $result);

        if ($method instanceof MethodModel) {
            $payment->method_id = $method->id;
            $payment->save();

            $this->recordConsent($payment, $method);
        }

        $this->payables->get($payment->payable_type)->secured($payment);
        $this->followUps->scheduleFor($payment);
    }

    private function saveMethod(PaymentModel $payment, PaymentResult $result): ?MethodModel
    {
        $customer = $payment->customer;

        if ($payment->setup_future_usage === SetupFutureUsage::None || $result->token === null || $payment->method_id !== null || ! $customer instanceof CustomerModel) {
            return null;
        }

        $context = $payment->encrypted_context ?? [];
        $address = is_array($context['billing_address'] ?? null) ? $context['billing_address'] : null;

        /** @var array<string, mixed>|null $address */
        return $this->saveMethod->execute($customer, SaveMethodData::fromGateway(
            $result->token,
            $result->method,
            $result->networkTransactionReference,
            $payment->agreement ?? Agreement::CardOnFile,
            $address,
        ));
    }

    private function recordConsent(PaymentModel $payment, MethodModel $method): void
    {
        $context = $payment->encrypted_context ?? [];
        $consent = is_array($context['consent'] ?? null) ? $context['consent'] : [];
        $string = static fn (array $values, string $key): ?string => is_string($values[$key] ?? null) ? $values[$key] : null;

        $this->recordConsent->execute(new RecordConsentData(
            payerType: $payment->payer_type,
            payerId: $payment->payer_id,
            agreement: $payment->agreement ?? Agreement::CardOnFile,
            granted: true,
            source: RecordConsentData::SOURCE_CHECKOUT,
            paymentId: $payment->id,
            noticeVersion: $string($consent, 'notice_version'),
            noticeText: $string($consent, 'notice_text'),
            ipAddress: $string($context, 'ip_address'),
            userAgent: $string($context, 'user_agent'),
            tokenHash: $method->token_hash,
            reference: $payment->reference,
        ));
    }

    /**
     * The outcome event for the new status, built now (inside the
     * transaction, from what was just written) and dispatched after commit.
     *
     * @return (Closure(): void)|null
     */
    private function announcement(PaymentModel $payment, PaymentStatus $before): ?Closure
    {
        $snapshot = PaymentSnapshot::of($payment, $before);

        return match ($payment->status) {
            PaymentStatus::Succeeded => (function () use ($snapshot, $payment): Closure {
                $receipt = $this->receipt($payment);

                return static function () use ($snapshot, $receipt): void {
                    PaymentSucceededActionEvent::dispatch($snapshot, $receipt);
                };
            })(),
            PaymentStatus::Failed => static function () use ($snapshot): void {
                PaymentFailedActionEvent::dispatch($snapshot);
            },
            PaymentStatus::RequiresCapture => static function () use ($snapshot): void {
                PaymentRequiresCaptureActionEvent::dispatch($snapshot);
            },
            PaymentStatus::RequiresAction => static function () use ($snapshot): void {
                PaymentRequiresActionActionEvent::dispatch($snapshot);
            },
            PaymentStatus::Canceled => static function () use ($snapshot): void {
                PaymentCanceledActionEvent::dispatch($snapshot);
            },
            default => null,
        };
    }

    private function receipt(PaymentModel $payment): ReceiptData
    {
        $payable = $this->payables->get($payment->payable_type);
        $lines = [];

        foreach ($payment->lines()->orderBy('id')->get() as $line) {
            $lines[] = [
                'key' => $line->payable_key,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'amount' => $line->money()->toArray(),
                ...$payable->present($line),
            ];
        }

        $summary = $payment->method_summary ?? [];
        $string = static fn (string $key): ?string => is_string($summary[$key] ?? null) ? $summary[$key] : null;

        return new ReceiptData(
            paymentId: $payment->public_id,
            merchantReference: $payment->merchant_reference,
            payableType: $payment->payable_type,
            amount: $payment->money(),
            amountCaptured: Money::of($payment->amount_captured_minor, $payment->currency()),
            lines: $lines,
            methodType: $payment->method_type,
            methodBrand: $string('brand'),
            methodLastFour: $string('last_four'),
            reference: $payment->reference,
            paidAt: $payment->succeeded_at?->toDateTimeImmutable(),
        );
    }
}
