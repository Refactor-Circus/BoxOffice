<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Actions;

use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\FollowUp\Data\FollowUpOutcome;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Events\FollowUpOutcomeRecordedActionEvent;
use RefactorCircus\BoxOffice\Domains\FollowUp\Events\FollowUpOutcomeRecordingActionEvent;
use RefactorCircus\BoxOffice\Domains\FollowUp\Events\FollowUpOutcomeRecordingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Record how one delivery of a follow-up went (AC 52), the only writer of a
 * follow-up's outcome:
 *
 * - `delivered(receipt)` → `delivered`, with the receipt;
 * - `uncertain(code)` → `unknown` (never retried blindly);
 * - `retryable(code)` → `pending` (the next `dispatch-pending` delivers it);
 * - `failed(code)` → `failed`;
 * - `parked()` → `pending`, giving back the attempt it counted.
 *
 * A delivery's outcome names its `attempt_id`: it lands only while the
 * follow-up still carries that attempt and is `sending` or `unknown` (a
 * lease that expired meanwhile), so a late answer never overwrites a newer
 * attempt, a status check that settled it, or an operator's recovery.
 *
 * Without an attempt id it is an operator's recovery (`box-office:recover`):
 * it applies to an `unknown` or `failed` follow-up, clears the attempt, and
 * a `retryable` outcome starts over with no attempts counted. Returns the
 * follow-up; `wasChanged()` says whether the outcome landed.
 */
final class RecordFollowUpOutcomeAction extends Action
{
    protected function handle(FollowUpModel $followUp, FollowUpOutcome $outcome, ?string $attemptId = null): FollowUpModel
    {
        FollowUpOutcomeRecordingActionEvent::dispatch($followUp->id, $outcome->kind, $attemptId);

        try {
            $recorded = $this->perform($followUp, $outcome, $attemptId);
        } catch (Throwable $exception) {
            FollowUpOutcomeRecordingFailedActionEvent::dispatch($exception, $followUp->id, $outcome->kind, $attemptId);

            throw $exception;
        }

        FollowUpOutcomeRecordedActionEvent::dispatch($recorded);

        return $recorded;
    }

    private function perform(FollowUpModel $followUp, FollowUpOutcome $outcome, ?string $attemptId): FollowUpModel
    {
        $recorded = Tables::db()->transaction(function () use ($followUp, $outcome, $attemptId): FollowUpModel {
            $locked = FollowUpModel::query()->whereKey($followUp->id)->lockForUpdate()->firstOrFail();

            if (! self::accepts($locked, $attemptId)) {
                return $locked;
            }

            $this->apply($locked, $outcome, $attemptId === null);
            $locked->save();

            return $locked;
        });

        $followUp->setRawAttributes($recorded->getAttributes(), true);

        return $recorded;
    }

    /**
     * Whether the outcome may land on the follow-up as it now is.
     */
    private static function accepts(FollowUpModel $followUp, ?string $attemptId): bool
    {
        if ($attemptId === null) {
            return in_array($followUp->state, [FollowUpState::Unknown, FollowUpState::Failed], true);
        }

        return $followUp->attempt_id === $attemptId
            && in_array($followUp->state, [FollowUpState::Sending, FollowUpState::Unknown], true);
    }

    private function apply(FollowUpModel $followUp, FollowUpOutcome $outcome, bool $recovery): void
    {
        $followUp->lease_expires_at = null;
        $followUp->error_code = $outcome->code;

        if ($recovery) {
            $followUp->attempt_id = null;
        }

        match ($outcome->kind) {
            FollowUpOutcome::DELIVERED => $this->deliver($followUp, $outcome),
            FollowUpOutcome::UNCERTAIN => $followUp->state = FollowUpState::Unknown,
            FollowUpOutcome::FAILED => $followUp->state = FollowUpState::Failed,
            FollowUpOutcome::PARKED => $this->park($followUp),
            default => $this->retry($followUp, $recovery),
        };
    }

    private function deliver(FollowUpModel $followUp, FollowUpOutcome $outcome): void
    {
        $followUp->state = FollowUpState::Delivered;
        $followUp->receipt = $outcome->receipt ?? $followUp->receipt;
        $followUp->received_at = Carbon::now();
    }

    private function park(FollowUpModel $followUp): void
    {
        $followUp->state = FollowUpState::Pending;
        $followUp->attempts = max(0, $followUp->attempts - 1);
    }

    private function retry(FollowUpModel $followUp, bool $recovery): void
    {
        $followUp->state = FollowUpState::Pending;

        if ($recovery) {
            $followUp->attempts = 0;
            $followUp->status_attempts = 0;
            $followUp->status_next_at = null;
            $followUp->reconciliation = null;
        }
    }
}
