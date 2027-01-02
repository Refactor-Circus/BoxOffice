<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use Closure;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Data\DisputeNotice;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Events\DisputeClosedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\DisputeOpenedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\DisputeRecordedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\DisputeRecordingActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\DisputeRecordingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\DisputeUpdatedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\BoxOffice\Support\Transactions;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Record what a gateway said about a dispute on a payment (AC 31). Only
 * gateway notifications call it; defending a dispute stays in the
 * gateway's dashboard.
 *
 * Under the locks of the customer and the payment, the dispute named by
 * (payment, gateway reference) is created on first sight (`opened_at`, its
 * amount the notice's, else the payment's captured amount) or updated:
 * status, amount, reason and evidence deadline (a value the notice leaves
 * out is kept). Moving from an open status (`needs_response`,
 * `under_review`) to a closed one (`won`, `lost`, `accepted`) sets
 * `closed_at`; moving back reopens it. The payment's
 * `amount_disputed_minor` is then the sum of its open disputes.
 *
 * After the outermost commit it dispatches `DisputeOpened` (new),
 * `DisputeClosed` (closed now) or `DisputeUpdated` (anything else that
 * changed); a notice that changes nothing dispatches none of them. A
 * listener that throws is reported and does not undo the record.
 */
final class RecordDisputeAction extends Action
{
    protected function handle(PaymentModel $payment, DisputeNotice $notice): DisputeModel
    {
        $announced = [PaymentSnapshot::of($payment), $notice];

        DisputeRecordingActionEvent::dispatch(...$announced);

        try {
            $dispute = $this->perform($payment, $notice);
        } catch (Throwable $exception) {
            DisputeRecordingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        DisputeRecordedActionEvent::dispatch($dispute);

        return $dispute;
    }

    private function perform(PaymentModel $payment, DisputeNotice $notice): DisputeModel
    {
        /** @var list<Closure(): void> $announcements */
        $announcements = [];

        $dispute = Tables::db()->transaction(function () use ($payment, $notice, &$announcements): DisputeModel {
            if ($payment->customer_id !== null) {
                CustomerModel::query()->whereKey($payment->customer_id)->lockForUpdate()->first();
            }

            $locked = PaymentModel::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($notice->amount instanceof Money) {
                $locked->money()->assertSameCurrency($notice->amount);
            }

            $dispute = DisputeModel::query()
                ->where('payment_id', $locked->id)
                ->where('gateway_reference', $notice->reference)
                ->lockForUpdate()
                ->first();

            if ($dispute instanceof DisputeModel) {
                $announcements = $this->update($dispute, $notice);
            } else {
                [$dispute, $announcements] = $this->open($locked, $notice);
            }

            $locked->amount_disputed_minor = (int) DisputeModel::query()
                ->where('payment_id', $locked->id)
                ->whereIn('status', [DisputeStatus::NeedsResponse, DisputeStatus::UnderReview])
                ->sum('amount_minor');

            if ($locked->isDirty()) {
                $locked->save();
            }

            $payment->setRawAttributes($locked->getAttributes(), true);

            return $dispute->setRelation('payment', $locked);
        });

        foreach ($announcements as $announce) {
            Transactions::afterCommit(static function () use ($announce): void {
                rescue($announce);
            });
        }

        return $dispute;
    }

    /**
     * A dispute seen for the first time.
     *
     * @return array{0: DisputeModel, 1: list<Closure(): void>}
     */
    private function open(PaymentModel $payment, DisputeNotice $notice): array
    {
        $occurredAt = Carbon::instance($notice->occurredAt());
        $closed = ! self::isOpen($notice->status);
        $amount = $notice->amount ?? ($payment->amount_captured_minor > 0 ? $payment->money('amount_captured_minor') : $payment->money());

        $dispute = DisputeModel::query()->create([
            'payment_id' => $payment->id,
            'gateway_reference' => $notice->reference,
            'amount_minor' => $amount->minor,
            'currency' => $payment->currency,
            'reason' => $notice->reason,
            'status' => $notice->status,
            'evidence_due_by' => $notice->evidenceDueBy === null ? null : Carbon::instance($notice->evidenceDueBy),
            'opened_at' => $occurredAt,
            'closed_at' => $closed ? $occurredAt : null,
        ]);

        $snapshot = PaymentSnapshot::of($payment);
        $announcements = [static function () use ($dispute, $snapshot): void {
            DisputeOpenedActionEvent::dispatch($dispute, $snapshot);
        }];

        if ($closed) {
            $announcements[] = static function () use ($dispute): void {
                DisputeClosedActionEvent::dispatch($dispute);
            };
        }

        return [$dispute, $announcements];
    }

    /**
     * A dispute already on record.
     *
     * @return list<Closure(): void>
     */
    private function update(DisputeModel $dispute, DisputeNotice $notice): array
    {
        $previous = $dispute->status;
        $wasOpen = self::isOpen($previous);
        $isOpen = self::isOpen($notice->status);

        $dispute->status = $notice->status;
        $dispute->reason = $notice->reason ?? $dispute->reason;

        if ($notice->amount instanceof Money) {
            $dispute->amount_minor = $notice->amount->minor;
        }

        if ($notice->evidenceDueBy !== null) {
            $dispute->evidence_due_by = Carbon::instance($notice->evidenceDueBy);
        }

        if ($wasOpen && ! $isOpen) {
            $dispute->closed_at = Carbon::instance($notice->occurredAt());
        }

        if (! $wasOpen && $isOpen) {
            $dispute->closed_at = null;
        }

        if (! $dispute->isDirty()) {
            return [];
        }

        $dispute->save();

        if ($wasOpen && ! $isOpen) {
            return [static function () use ($dispute): void {
                DisputeClosedActionEvent::dispatch($dispute);
            }];
        }

        return [static function () use ($dispute, $previous): void {
            DisputeUpdatedActionEvent::dispatch($dispute, $previous === $dispute->status ? null : $previous);
        }];
    }

    private static function isOpen(DisputeStatus $status): bool
    {
        return $status === DisputeStatus::NeedsResponse || $status === DisputeStatus::UnderReview;
    }
}
