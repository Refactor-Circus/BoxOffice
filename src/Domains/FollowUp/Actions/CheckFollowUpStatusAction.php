<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Actions;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\FollowUp\Contracts\ChecksStatus;
use RefactorCircus\BoxOffice\Domains\FollowUp\Data\RemoteStatus;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\Reconciliation;
use RefactorCircus\BoxOffice\Domains\FollowUp\Events\FollowUpStatusCheckedActionEvent;
use RefactorCircus\BoxOffice\Domains\FollowUp\Events\FollowUpStatusCheckingActionEvent;
use RefactorCircus\BoxOffice\Domains\FollowUp\Events\FollowUpStatusCheckingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\FollowUp\Services\FollowUps;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Look up what the remote system holds for one follow-up (AC 53), when its
 * handler `ChecksStatus` and the follow-up is due: `unknown` or
 * `delivered`, last check not final, fewer than
 * `box-office.follow_ups.status.max_attempts` (24) checks, and
 * `status_next_at` passed.
 *
 * - nothing found → `not_found` (never authorises a resend);
 * - found, but not this payment's (`matches()` false) → `mismatch`;
 * - found and matching → the follow-up is `delivered` (an `unknown` one is
 *   settled), `matched` when the remote state is final, else `pending`;
 * - the lookup throws a permanent 4xx → `failed`; anything else →
 *   `unavailable`.
 *
 * Every check counts, records the remote states and `checked_at`, and sets
 * the next one `status.interval_minutes` (5) later. Returns the follow-up;
 * one not due comes back unchanged.
 */
final class CheckFollowUpStatusAction extends Action
{
    /**
     * Client errors that may pass: timeouts, too early, too many requests.
     *
     * @var list<int>
     */
    private const array TRANSIENT_CLIENT_ERRORS = [408, 425, 429];

    public function __construct(
        private readonly FollowUps $followUps,
        private readonly Repository $config,
    ) {}

    protected function handle(FollowUpModel $followUp): FollowUpModel
    {
        FollowUpStatusCheckingActionEvent::dispatch($followUp->id, $followUp->name);

        try {
            $checked = $this->perform($followUp);
        } catch (Throwable $exception) {
            FollowUpStatusCheckingFailedActionEvent::dispatch($exception, $followUp->id, $followUp->name);

            throw $exception;
        }

        FollowUpStatusCheckedActionEvent::dispatch($checked);

        return $checked;
    }

    /**
     * Whether the follow-up is due a check now.
     */
    public function isDue(FollowUpModel $followUp): bool
    {
        if (! in_array($followUp->state, [FollowUpState::Unknown, FollowUpState::Delivered], true)) {
            return false;
        }

        if ($followUp->reconciliation?->isFinal() === true || $followUp->status_attempts >= $this->maxAttempts()) {
            return false;
        }

        if ($followUp->status_next_at !== null && $followUp->status_next_at->isFuture()) {
            return false;
        }

        return $this->followUps->has($followUp->name) && $this->followUps->handler($followUp->name) instanceof ChecksStatus;
    }

    private function perform(FollowUpModel $followUp): FollowUpModel
    {
        if (! $this->isDue($followUp)) {
            return $followUp;
        }

        $handler = $this->followUps->handler($followUp->name);

        if (! $handler instanceof ChecksStatus) {
            return $followUp;
        }

        [$reconciliation, $status] = $this->lookUp($handler, $followUp);

        $checked = Tables::db()->transaction(function () use ($followUp, $reconciliation, $status): FollowUpModel {
            $locked = FollowUpModel::query()->whereKey($followUp->id)->lockForUpdate()->firstOrFail();

            // Something else (a late delivery, an operator) settled it meanwhile.
            if (! in_array($locked->state, [FollowUpState::Unknown, FollowUpState::Delivered], true)) {
                return $locked;
            }

            $this->record($locked, $reconciliation, $status);
            $locked->save();

            return $locked;
        });

        $followUp->setRawAttributes($checked->getAttributes(), true);

        return $checked;
    }

    /**
     * @return array{0: Reconciliation, 1: RemoteStatus|null}
     */
    private function lookUp(ChecksStatus $handler, FollowUpModel $followUp): array
    {
        $payment = $followUp->payment;

        try {
            $status = $handler->lookup($payment, $followUp);

            if (! $status instanceof RemoteStatus) {
                return [Reconciliation::NotFound, null];
            }

            if (! $handler->matches($payment, $followUp, $status)) {
                return [Reconciliation::Mismatch, $status];
            }

            return [$status->final ? Reconciliation::Matched : Reconciliation::Pending, $status];
        } catch (Throwable $exception) {
            return [self::isPermanent($exception) ? Reconciliation::Failed : Reconciliation::Unavailable, null];
        }
    }

    private function record(FollowUpModel $followUp, Reconciliation $reconciliation, ?RemoteStatus $status): void
    {
        $now = Carbon::now();

        $followUp->reconciliation = $reconciliation;
        $followUp->status_attempts++;
        $followUp->checked_at = $now;
        $followUp->status_next_at = $now->copy()->addMinutes($this->intervalMinutes());

        if ($status !== null) {
            $followUp->remote_delivery_state = self::truncate($status->deliveryState);
            $followUp->remote_processor_state = self::truncate($status->processorState);
        }

        if ($reconciliation === Reconciliation::Matched || $reconciliation === Reconciliation::Pending) {
            $settled = $followUp->state === FollowUpState::Unknown;

            $followUp->state = FollowUpState::Delivered;
            $followUp->receipt ??= $status?->receipt;
            $followUp->lease_expires_at = null;

            if ($settled) {
                $followUp->error_code = null;
                $followUp->received_at = $now;
            }
        }
    }

    /**
     * Whether the lookup was refused for good: a 4xx other than a timeout or
     * a rate limit.
     */
    private static function isPermanent(Throwable $exception): bool
    {
        $status = match (true) {
            $exception instanceof RequestException => $exception->response->status(),
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            default => null,
        };

        return $status !== null && $status >= 400 && $status < 500 && ! in_array($status, self::TRANSIENT_CLIENT_ERRORS, true);
    }

    private static function truncate(?string $state): ?string
    {
        return $state === null ? null : mb_substr($state, 0, 64);
    }

    private function maxAttempts(): int
    {
        $attempts = $this->config->get('box-office.follow_ups.status.max_attempts', 24);

        return is_numeric($attempts) ? max(1, (int) $attempts) : 24;
    }

    private function intervalMinutes(): int
    {
        $minutes = $this->config->get('box-office.follow_ups.status.interval_minutes', 5);

        return is_numeric($minutes) ? max(1, (int) $minutes) : 5;
    }
}
