<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Actions;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RefactorCircus\BoxOffice\Domains\FollowUp\Contracts\FollowUp;
use RefactorCircus\BoxOffice\Domains\FollowUp\Data\FollowUpOutcome;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Events\FollowUpDeliveredActionEvent;
use RefactorCircus\BoxOffice\Domains\FollowUp\Events\FollowUpDeliveringActionEvent;
use RefactorCircus\BoxOffice\Domains\FollowUp\Events\FollowUpDeliveringFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\FollowUp\Services\FollowUps;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Deliver one follow-up (AC 52), as `DeliverFollowUpJob` does:
 *
 * 1. Claim it under lock: only a `pending` follow-up whose handler is
 *    registered is claimed. One that already used
 *    `box-office.follow_ups.max_attempts` (3) becomes `failed`
 *    (`attempts_exhausted`); otherwise it becomes `sending` with one more
 *    attempt, a new `attempt_id` and a lease of
 *    `max(lease_seconds, timeout + 60)` seconds.
 * 2. Call the handler's `deliver()` outside any transaction.
 * 3. Record its outcome through `RecordFollowUpOutcomeAction`, for this
 *    attempt only. A connection error, or anything else the handler throws,
 *    is `uncertain` (`unknown`): it may have reached the remote system, so
 *    it is never sent again without evidence. Other throwables are
 *    reported.
 *
 * Returns the follow-up as it ends; one that was not claimed comes back
 * unchanged.
 */
final class DeliverFollowUpAction extends Action
{
    public const string ATTEMPTS_EXHAUSTED = 'attempts_exhausted';

    public const string CONNECTION_ERROR = 'connection_error';

    public const string DELIVERY_ERROR = 'delivery_error';

    public function __construct(
        private readonly FollowUps $followUps,
        private readonly RecordFollowUpOutcomeAction $recordOutcome,
        private readonly Repository $config,
    ) {}

    protected function handle(FollowUpModel $followUp): FollowUpModel
    {
        FollowUpDeliveringActionEvent::dispatch($followUp->id, $followUp->name);

        try {
            $delivered = $this->perform($followUp);
        } catch (Throwable $exception) {
            FollowUpDeliveringFailedActionEvent::dispatch($exception, $followUp->id, $followUp->name);

            throw $exception;
        }

        FollowUpDeliveredActionEvent::dispatch($delivered);

        return $delivered;
    }

    private function perform(FollowUpModel $followUp): FollowUpModel
    {
        if (! $this->followUps->has($followUp->name)) {
            return $followUp;
        }

        $handler = $this->followUps->handler($followUp->name);
        $attemptId = $this->claim($followUp, $handler);

        if ($attemptId === null) {
            return $followUp;
        }

        return $this->recordOutcome->execute($followUp, $this->deliver($handler, $followUp), $attemptId);
    }

    /**
     * Take the follow-up for one attempt and return the attempt's id, or
     * null when it was not taken: not `pending` (another worker has it, or
     * it is settled), or failed now that its attempts are used up. The
     * caller's model sees the follow-up as it now is.
     */
    private function claim(FollowUpModel $followUp, FollowUp $handler): ?string
    {
        [$locked, $attemptId] = Tables::db()->transaction(function () use ($followUp, $handler): array {
            $locked = FollowUpModel::query()->whereKey($followUp->id)->lockForUpdate()->firstOrFail();

            if ($locked->state !== FollowUpState::Pending) {
                return [$locked, null];
            }

            if ($locked->attempts >= $this->maxAttempts()) {
                $locked->state = FollowUpState::Failed;
                $locked->error_code = self::ATTEMPTS_EXHAUSTED;
                $locked->save();

                return [$locked, null];
            }

            $now = Carbon::now();

            $locked->state = FollowUpState::Sending;
            $locked->attempts++;
            $locked->attempt_id = (string) Str::ulid();
            $locked->attempted_at = $now;
            $locked->lease_expires_at = $now->copy()->addSeconds(max($this->leaseSeconds(), $handler->timeout() + 60));
            $locked->save();

            return [$locked, $locked->attempt_id];
        });

        $followUp->setRawAttributes($locked->getAttributes(), true);

        return $attemptId;
    }

    private function deliver(FollowUp $handler, FollowUpModel $followUp): FollowUpOutcome
    {
        try {
            return $handler->deliver($followUp->payment, $followUp);
        } catch (ConnectionException) {
            return FollowUpOutcome::uncertain(self::CONNECTION_ERROR);
        } catch (Throwable $exception) {
            report($exception);

            return FollowUpOutcome::uncertain(self::DELIVERY_ERROR);
        }
    }

    private function maxAttempts(): int
    {
        $attempts = $this->config->get('box-office.follow_ups.max_attempts', 3);

        return is_numeric($attempts) ? max(1, (int) $attempts) : 3;
    }

    private function leaseSeconds(): int
    {
        $seconds = $this->config->get('box-office.follow_ups.lease_seconds', 300);

        return is_numeric($seconds) ? max(1, (int) $seconds) : 300;
    }
}
