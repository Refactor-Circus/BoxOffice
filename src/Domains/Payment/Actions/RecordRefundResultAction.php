<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use Closure;
use LogicException;
use RefactorCircus\BoxOffice\Domains\Payable\Services\PayableRegistry;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ReceiptData;
use RefactorCircus\BoxOffice\Domains\Payment\Data\RecordedRefundResult;
use RefactorCircus\BoxOffice\Domains\Payment\Data\RefundResult;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Origin;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\RefundStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\ResultOutcome;
use RefactorCircus\BoxOffice\Domains\Payment\Events\RefundFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\RefundResultRecordedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\RefundResultRecordingActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\RefundResultRecordingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\RefundSucceededActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\BoxOffice\Support\Transactions;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Record a refund's outcome (AC 30): the gateway's synchronous answer to
 * `CreateRefundAction`, or a webhook.
 *
 * Under the locks of the customer, the payment and the refund, it finds
 * the refund (the one given, else the payment's refund with the result's
 * gateway reference). None found: the gateway refunded something the
 * package never asked for, recorded as a new refund with
 * `origin: external` for the result's amount (else everything captured and
 * not yet refunded) and reason.
 *
 * - The refund's own status again is a repeat (`repeated`).
 * - `pending` moves anywhere; `unknown` to `succeeded`, `failed` or
 *   `canceled`; `succeeded` only to `failed` (the gateway reversed it: its
 *   amount comes off `amount_refunded_minor`). Anything else is
 *   `out_of_order` and changes nothing.
 * - `succeeded` adds the amount to `amount_refunded_minor` and calls
 *   `Payable::refunded()` inside the transaction; `RefundSucceeded` (with
 *   the payment's receipt) dispatches after the outermost commit.
 *   `failed` dispatches `RefundFailed`. A listener that throws is reported
 *   and does not undo the refund.
 *
 * The payment's status never changes: a fully refunded payment stays
 * `succeeded`. Its transaction nests as a savepoint inside a caller's.
 */
final class RecordRefundResultAction extends Action
{
    public function __construct(
        private readonly PayableRegistry $payables,
    ) {}

    protected function handle(PaymentModel $payment, RefundResult $result, ?RefundModel $refund = null): RecordedRefundResult
    {
        $announced = [PaymentSnapshot::of($payment), $result->status, $result->reference];

        RefundResultRecordingActionEvent::dispatch(...$announced);

        try {
            $recorded = $this->perform($payment, $result, $refund);
        } catch (Throwable $exception) {
            RefundResultRecordingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        RefundResultRecordedActionEvent::dispatch($recorded->refund, $recorded->outcome);

        return $recorded;
    }

    private function perform(PaymentModel $payment, RefundResult $result, ?RefundModel $refund): RecordedRefundResult
    {
        /** @var Closure(): void|null $announce */
        $announce = null;

        $recorded = Tables::db()->transaction(function () use ($payment, $result, $refund, &$announce): RecordedRefundResult {
            if ($payment->customer_id !== null) {
                CustomerModel::query()->whereKey($payment->customer_id)->lockForUpdate()->first();
            }

            $locked = PaymentModel::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $target = $this->find($locked, $result, $refund);
            $before = $target?->status;

            if (! $target instanceof RefundModel) {
                $target = $this->external($locked, $result);
            } elseif ($result->status === $before) {
                $target->reference ??= $result->reference;

                if ($target->isDirty()) {
                    $target->save();
                }

                return new RecordedRefundResult($target->setRelation('payment', $locked), ResultOutcome::Repeated, $before);
            } elseif (! self::canMove($target->status, $result->status)) {
                return new RecordedRefundResult($target->setRelation('payment', $locked), ResultOutcome::OutOfOrder, $before);
            }

            $announce = $this->apply($locked, $target, $result);

            return new RecordedRefundResult($target->setRelation('payment', $locked), ResultOutcome::Applied, $before);
        });

        if ($announce !== null) {
            Transactions::afterCommit(static function () use ($announce): void {
                rescue($announce);
            });
        }

        // The caller's models see what was recorded.
        $payment->setRawAttributes($recorded->refund->payment->getAttributes(), true);
        $refund?->setRawAttributes($recorded->refund->getAttributes(), true);

        return $recorded;
    }

    /**
     * The refund the result is about, locked: the one given, else the
     * payment's refund with the result's gateway reference.
     */
    private function find(PaymentModel $payment, RefundResult $result, ?RefundModel $refund): ?RefundModel
    {
        $query = RefundModel::query()->where('payment_id', $payment->id)->lockForUpdate();

        if ($refund instanceof RefundModel) {
            return $query->whereKey($refund->id)->first();
        }

        return $result->reference === null ? null : $query->where('reference', $result->reference)->first();
    }

    /**
     * A refund made outside the package, recorded `pending` with
     * `origin: external`; the result is then applied to it.
     */
    private function external(PaymentModel $payment, RefundResult $result): RefundModel
    {
        if ($result->reference === null) {
            throw new LogicException('A refund result names neither a refund nor a gateway reference.');
        }

        $amount = $result->amount ?? $payment->money('amount_captured_minor')->subtract($payment->money('amount_refunded_minor'));
        $payment->money()->assertSameCurrency($amount);

        return RefundModel::query()->create([
            'origin' => Origin::External,
            'payment_id' => $payment->id,
            'amount_minor' => $amount->minor,
            'currency' => $payment->currency,
            'reason' => $result->reason === null ? null : mb_substr($result->reason, 0, 32),
            'status' => RefundStatus::Pending,
            'reference' => $result->reference,
        ]);
    }

    /**
     * Apply the result, and return the outcome event to dispatch after
     * commit, if any.
     *
     * @return (Closure(): void)|null
     */
    private function apply(PaymentModel $payment, RefundModel $refund, RefundResult $result): ?Closure
    {
        $before = $refund->status;

        $refund->status = $result->status;
        $refund->reference ??= $result->reference;

        if ($result->status === RefundStatus::Failed || $result->status === RefundStatus::Unknown) {
            $refund->failure_code = $result->failureCode;
        }

        $refund->save();

        if ($result->status === RefundStatus::Succeeded) {
            $payment->amount_refunded_minor += $refund->amount_minor;
            $payment->save();

            $payable = $this->payables->get($payment->payable_type);
            $payable->refunded($payment, $refund);

            $snapshot = PaymentSnapshot::of($payment);
            $receipt = ReceiptData::for($payment, $payable);

            return static function () use ($refund, $snapshot, $receipt): void {
                RefundSucceededActionEvent::dispatch($refund, $snapshot, $receipt);
            };
        }

        if ($result->status === RefundStatus::Failed) {
            if ($before === RefundStatus::Succeeded) {
                $payment->amount_refunded_minor = max(0, $payment->amount_refunded_minor - $refund->amount_minor);
                $payment->save();
            }

            $snapshot = PaymentSnapshot::of($payment);

            return static function () use ($refund, $snapshot): void {
                RefundFailedActionEvent::dispatch($refund, $snapshot);
            };
        }

        return null;
    }

    private static function canMove(RefundStatus $from, RefundStatus $to): bool
    {
        return match ($from) {
            RefundStatus::Pending => true,
            RefundStatus::Unknown => $to !== RefundStatus::Pending,
            RefundStatus::Succeeded => $to === RefundStatus::Failed,
            RefundStatus::Failed, RefundStatus::Canceled => false,
        };
    }
}
