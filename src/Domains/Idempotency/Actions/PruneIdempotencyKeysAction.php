<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Actions;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Idempotency\Events\IdempotencyKeysPrunedActionEvent;
use RefactorCircus\BoxOffice\Domains\Idempotency\Events\IdempotencyKeysPruningActionEvent;
use RefactorCircus\BoxOffice\Domains\Idempotency\Events\IdempotencyKeysPruningFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Delete idempotency keys past their `expires_at`, and locks (abandoned
 * requests) older than `box-office.idempotency.retention_hours`, whatever
 * their `expires_at` says. Returns how many were deleted.
 *
 * A pruned key no longer replays: a retry runs again, and the record it
 * would create is found by its `request_key` instead of made twice.
 */
final class PruneIdempotencyKeysAction extends Action
{
    public function __construct(private readonly Repository $config) {}

    protected function handle(?CarbonInterface $now = null): int
    {
        $now ??= Carbon::now();

        IdempotencyKeysPruningActionEvent::dispatch($now);

        try {
            $pruned = $this->perform($now);
        } catch (Throwable $exception) {
            IdempotencyKeysPruningFailedActionEvent::dispatch($exception, $now);

            throw $exception;
        }

        IdempotencyKeysPrunedActionEvent::dispatch($pruned);

        return $pruned;
    }

    private function perform(CarbonInterface $now): int
    {
        $abandonedBefore = $now->copy()->subHours($this->retentionHours());

        return Tables::db()->transaction(fn (): int => IdempotencyKeyModel::query()
            ->where('expires_at', '<=', $now)
            ->orWhere(fn (Builder $query): Builder => $query->whereNull('response_status')->where('locked_at', '<=', $abandonedBefore))
            ->delete());
    }

    private function retentionHours(): int
    {
        $hours = $this->config->get('box-office.idempotency.retention_hours', 24);

        return is_numeric($hours) ? max(1, (int) $hours) : 24;
    }
}
