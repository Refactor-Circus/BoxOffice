<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use LogicException;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CaptureResult;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentResult;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Data\RecordedCaptureResult;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Origin;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\ResultOutcome;
use RefactorCircus\BoxOffice\Domains\Payment\Events\CaptureResultRecordedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\CaptureResultRecordingActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\CaptureResultRecordingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Record a capture's outcome (AC 28): the gateway's synchronous answer to
 * `CapturePaymentAction`, or a webhook.
 *
 * Under the locks of the customer, the payment and the capture, it finds
 * the capture (the one given, else the payment's capture with the result's
 * gateway reference). None found: the gateway captured something the
 * package never asked for (its dashboard, an ERP), recorded as a new
 * capture with `origin: external` for the result's amount (else everything
 * still capturable).
 *
 * - The capture's own status again is a repeat (`repeated`): a missing
 *   reference is filled in.
 * - `pending` moves anywhere; `unknown` to `succeeded` or `failed`;
 *   `succeeded` only to `failed` (a capture the gateway later reports as
 *   failed: its amount comes off `amount_captured_minor`). Anything else is
 *   `out_of_order` and changes nothing.
 * - `succeeded` adds the amount to `amount_captured_minor` and takes it off
 *   `amount_capturable_minor`. When nothing more will be captured (the
 *   capture is `final`, the gateway does not support multiple captures, or
 *   nothing capturable remains) a payment in `requires_capture` moves to
 *   `succeeded` through `RecordPaymentResultAction`, which releases the
 *   rest of the authorisation and calls `Payable::captured()`.
 * - `failed` keeps the authorisation: the payment stays in
 *   `requires_capture`. `unknown` waits for a webhook or an operator.
 *
 * Its transaction nests as a savepoint inside a caller's (a webhook job's).
 * Applying the same gateway reference twice is a repeat, never a second
 * capture: `(payment_id, reference)` is unique.
 */
final class RecordCaptureResultAction extends Action
{
    public function __construct(
        private readonly GatewayManager $gateways,
        private readonly RecordPaymentResultAction $recordResult,
    ) {}

    protected function handle(PaymentModel $payment, CaptureResult $result, ?CaptureModel $capture = null): RecordedCaptureResult
    {
        $announced = [PaymentSnapshot::of($payment), $result->status, $result->reference];

        CaptureResultRecordingActionEvent::dispatch(...$announced);

        try {
            $recorded = $this->perform($payment, $result, $capture);
        } catch (Throwable $exception) {
            CaptureResultRecordingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        CaptureResultRecordedActionEvent::dispatch($recorded->capture, $recorded->outcome);

        return $recorded;
    }

    private function perform(PaymentModel $payment, CaptureResult $result, ?CaptureModel $capture): RecordedCaptureResult
    {
        $recorded = Tables::db()->transaction(function () use ($payment, $result, $capture): RecordedCaptureResult {
            if ($payment->customer_id !== null) {
                CustomerModel::query()->whereKey($payment->customer_id)->lockForUpdate()->first();
            }

            $locked = PaymentModel::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $target = $this->find($locked, $result, $capture);

            if (! $target instanceof CaptureModel) {
                return $this->external($locked, $result);
            }

            $before = $target->status;

            if ($result->status === $before) {
                $target->reference ??= $result->reference;

                if ($target->isDirty()) {
                    $target->save();
                }

                return new RecordedCaptureResult($target->setRelation('payment', $locked), ResultOutcome::Repeated, $before);
            }

            if (! self::canMove($before, $result->status)) {
                return new RecordedCaptureResult($target->setRelation('payment', $locked), ResultOutcome::OutOfOrder, $before);
            }

            $this->apply($locked, $target, $result);

            return new RecordedCaptureResult($target->setRelation('payment', $locked), ResultOutcome::Applied, $before);
        });

        // The caller's models see what was recorded.
        $payment->setRawAttributes($recorded->capture->payment->getAttributes(), true);
        $capture?->setRawAttributes($recorded->capture->getAttributes(), true);

        return $recorded;
    }

    /**
     * The capture the result is about, locked: the one given, else the
     * payment's capture with the result's gateway reference.
     */
    private function find(PaymentModel $payment, CaptureResult $result, ?CaptureModel $capture): ?CaptureModel
    {
        $query = CaptureModel::query()->where('payment_id', $payment->id)->lockForUpdate();

        if ($capture instanceof CaptureModel) {
            return $query->whereKey($capture->id)->first();
        }

        return $result->reference === null ? null : $query->where('reference', $result->reference)->first();
    }

    /**
     * A capture made outside the package: recorded with `origin: external`,
     * then the result applied to it as to any other.
     */
    private function external(PaymentModel $payment, CaptureResult $result): RecordedCaptureResult
    {
        if ($result->reference === null) {
            throw new LogicException('A capture result names neither a capture nor a gateway reference.');
        }

        $amount = $result->amount ?? $payment->money('amount_capturable_minor');
        $payment->money()->assertSameCurrency($amount);

        $capture = CaptureModel::query()->create([
            'origin' => Origin::External,
            'payment_id' => $payment->id,
            'amount_minor' => $amount->minor,
            'currency' => $payment->currency,
            'final' => $result->final,
            'status' => CaptureStatus::Pending,
            'reference' => $result->reference,
        ]);

        if ($result->status !== CaptureStatus::Pending) {
            $this->apply($payment, $capture, $result);
        }

        return new RecordedCaptureResult($capture->setRelation('payment', $payment), ResultOutcome::Applied, null);
    }

    private function apply(PaymentModel $payment, CaptureModel $capture, CaptureResult $result): void
    {
        $before = $capture->status;

        $capture->status = $result->status;
        $capture->reference ??= $result->reference;
        $capture->final = $capture->final || $result->final;

        if ($result->status === CaptureStatus::Failed || $result->status === CaptureStatus::Unknown) {
            $capture->failure_code = $result->failureCode;
        }

        $capture->save();

        if ($result->status === CaptureStatus::Succeeded) {
            $this->captured($payment, $capture);
        }

        if ($before === CaptureStatus::Succeeded && $result->status === CaptureStatus::Failed) {
            $payment->amount_captured_minor = max(0, $payment->amount_captured_minor - $capture->amount_minor);
            $payment->save();
        }
    }

    /**
     * Add the capture to the payment's totals, and close the payment when
     * nothing more will be captured.
     */
    private function captured(PaymentModel $payment, CaptureModel $capture): void
    {
        $payment->amount_captured_minor += $capture->amount_minor;
        $payment->amount_capturable_minor = max(0, $payment->amount_capturable_minor - $capture->amount_minor);
        $payment->save();

        $closes = $capture->final
            || $payment->amount_capturable_minor === 0
            || ! $this->gateways->gateway($payment->gateway)->capabilities()->multipleCaptures;

        if ($closes && $payment->status === PaymentStatus::RequiresCapture) {
            $this->recordResult->execute($payment, PaymentResult::succeeded());
        }
    }

    private static function canMove(CaptureStatus $from, CaptureStatus $to): bool
    {
        return match ($from) {
            CaptureStatus::Pending => true,
            CaptureStatus::Unknown => $to === CaptureStatus::Succeeded || $to === CaptureStatus::Failed,
            CaptureStatus::Succeeded => $to === CaptureStatus::Failed,
            CaptureStatus::Failed => false,
        };
    }
}
