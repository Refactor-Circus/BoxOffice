<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Actions;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\Reconciliation;
use RefactorCircus\BoxOffice\Domains\FollowUp\Events\PaymentIssuesReportedActionEvent;
use RefactorCircus\BoxOffice\Domains\FollowUp\Events\PaymentIssuesReportingActionEvent;
use RefactorCircus\BoxOffice\Domains\FollowUp\Events\PaymentIssuesReportingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\FollowUp\Exceptions\PaymentRequiresAttentionException;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\RefundStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Report what needs an operator (AC 55), each as a
 * `PaymentRequiresAttentionException` through `report()`, carrying only a
 * public id and the issue:
 *
 * - `payment_unknown`: a payment whose outcome is unknown;
 * - `payment_processing`: a payment `processing` for longer than
 *   `box-office.recovery.report_after_minutes` (15);
 * - `capture_pending`, `capture_unknown`, `refund_pending`,
 *   `refund_unknown`: an operation in flight for longer than that;
 * - `dispute_evidence_due`: an open dispute whose evidence is due within
 *   three days (or overdue);
 * - `follow_up_unknown`, `follow_up_failed`, `follow_up_mismatch`
 *   (the remote holds another record) and `follow_up_conflict` (delivered,
 *   but the remote holds nothing), with the follow-up's name, under the
 *   payment's public id.
 *
 * Each issue is reported at most once a day. A follow-up keeps the time in
 * its own `issue_reported_at` (by issue), written without touching
 * `updated_at`; for payments, operations and disputes the checkpoint is a
 * cache entry per issue and public id that lives 24 hours (a cleared cache
 * reports again, never less). Returns how many issues were reported.
 */
final class ReportPaymentIssuesAction extends Action
{
    public const int EVIDENCE_WARNING_DAYS = 3;

    public const int REPORT_EVERY_HOURS = 24;

    public function __construct(
        private readonly Cache $cache,
        private readonly Repository $config,
    ) {}

    protected function handle(?CarbonInterface $now = null): int
    {
        $now = Carbon::instance($now ?? Carbon::now());

        PaymentIssuesReportingActionEvent::dispatch($now);

        try {
            $reported = $this->perform($now);
        } catch (Throwable $exception) {
            PaymentIssuesReportingFailedActionEvent::dispatch($exception, $now);

            throw $exception;
        }

        PaymentIssuesReportedActionEvent::dispatch($reported);

        return $reported;
    }

    private function perform(Carbon $now): int
    {
        $before = $now->copy()->subMinutes($this->reportAfterMinutes());

        return $this->payments($before)
            + $this->captures($before)
            + $this->refunds($before)
            + $this->disputes($now)
            + $this->followUps($now);
    }

    private function payments(CarbonInterface $before): int
    {
        $reported = 0;

        foreach (PaymentModel::query()->where('status', PaymentStatus::Unknown)->lazyById() as $payment) {
            $reported += $this->once($payment->public_id, 'payment_unknown');
        }

        foreach (PaymentModel::query()->where('status', PaymentStatus::Processing)->where('updated_at', '<=', $before)->lazyById() as $payment) {
            $reported += $this->once($payment->public_id, 'payment_processing');
        }

        return $reported;
    }

    private function captures(CarbonInterface $before): int
    {
        $reported = 0;
        $query = CaptureModel::query()
            ->whereIn('status', [CaptureStatus::Pending, CaptureStatus::Unknown])
            ->where('updated_at', '<=', $before);

        foreach ($query->lazyById() as $capture) {
            $reported += $this->once($capture->public_id, 'capture_'.$capture->status->value);
        }

        return $reported;
    }

    private function refunds(CarbonInterface $before): int
    {
        $reported = 0;
        $query = RefundModel::query()
            ->whereIn('status', [RefundStatus::Pending, RefundStatus::Unknown])
            ->where('updated_at', '<=', $before);

        foreach ($query->lazyById() as $refund) {
            $reported += $this->once($refund->public_id, 'refund_'.$refund->status->value);
        }

        return $reported;
    }

    private function disputes(Carbon $now): int
    {
        $reported = 0;
        $query = DisputeModel::query()
            ->whereIn('status', [DisputeStatus::NeedsResponse, DisputeStatus::UnderReview])
            ->whereNotNull('evidence_due_by')
            ->where('evidence_due_by', '<=', $now->copy()->addDays(self::EVIDENCE_WARNING_DAYS));

        foreach ($query->lazyById() as $dispute) {
            $reported += $this->once($dispute->public_id, 'dispute_evidence_due');
        }

        return $reported;
    }

    private function followUps(Carbon $now): int
    {
        $reported = 0;
        $query = FollowUpModel::query()
            ->with('payment:id,public_id')
            ->where(static function (Builder $query): void {
                $query->whereIn('state', [FollowUpState::Unknown, FollowUpState::Failed])
                    ->orWhere('reconciliation', Reconciliation::Mismatch)
                    ->orWhere(static function (Builder $query): void {
                        $query->where('state', FollowUpState::Delivered)->where('reconciliation', Reconciliation::NotFound);
                    });
            });

        foreach ($query->lazyById() as $followUp) {
            $issue = self::followUpIssue($followUp);

            if ($issue !== null && $this->reportFollowUp($followUp, $issue, $now)) {
                $reported++;
            }
        }

        return $reported;
    }

    private static function followUpIssue(FollowUpModel $followUp): ?string
    {
        return match (true) {
            $followUp->reconciliation === Reconciliation::Mismatch => 'follow_up_mismatch',
            $followUp->state === FollowUpState::Unknown => 'follow_up_unknown',
            $followUp->state === FollowUpState::Failed => 'follow_up_failed',
            $followUp->state === FollowUpState::Delivered && $followUp->reconciliation === Reconciliation::NotFound => 'follow_up_conflict',
            default => null,
        };
    }

    /**
     * Report a follow-up's issue unless it was reported in the last day,
     * and keep the time on the row without touching `updated_at` (which
     * drives the quiet period and the dispatch of pending follow-ups).
     */
    private function reportFollowUp(FollowUpModel $followUp, string $issue, Carbon $now): bool
    {
        return Tables::db()->transaction(function () use ($followUp, $issue, $now): bool {
            $locked = FollowUpModel::query()->whereKey($followUp->id)->lockForUpdate()->first();

            if (! $locked instanceof FollowUpModel) {
                return false;
            }

            $checkpoints = $locked->issue_reported_at ?? [];
            $last = isset($checkpoints[$issue]) ? Carbon::parse($checkpoints[$issue]) : null;

            if ($last !== null && $last->greaterThan($now->copy()->subHours(self::REPORT_EVERY_HOURS))) {
                return false;
            }

            $checkpoints[$issue] = $now->toIso8601String();

            FollowUpModel::query()->whereKey($locked->id)->toBase()->update([
                'issue_reported_at' => json_encode($checkpoints, JSON_THROW_ON_ERROR),
            ]);

            report(new PaymentRequiresAttentionException($followUp->payment->public_id, $issue.':'.$followUp->name));

            return true;
        });
    }

    /**
     * Report the issue unless it was reported for this public id in the
     * last day. Returns 1 when reported.
     */
    private function once(string $publicId, string $issue): int
    {
        if (! $this->cache->add('box-office:issue:'.$issue.':'.$publicId, true, Carbon::now()->addHours(self::REPORT_EVERY_HOURS))) {
            return 0;
        }

        report(new PaymentRequiresAttentionException($publicId, $issue));

        return 1;
    }

    private function reportAfterMinutes(): int
    {
        $minutes = $this->config->get('box-office.recovery.report_after_minutes', 15);

        return is_numeric($minutes) ? max(1, (int) $minutes) : 15;
    }
}
