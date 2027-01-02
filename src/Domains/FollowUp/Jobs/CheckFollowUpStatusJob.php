<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use RefactorCircus\BoxOffice\Domains\FollowUp\Actions\CheckFollowUpStatusAction;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\Reconciliation;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use Throwable;

/**
 * Check the remote status of every follow-up that is due one (AC 53),
 * queued every five minutes by the schedule while
 * `box-office.follow_ups.status.enabled` is true (and doing nothing when it
 * is not, should one still be queued). Candidates are `unknown` or
 * `delivered` follow-ups whose last check was not final;
 * `CheckFollowUpStatusAction` decides which are due. A check that throws
 * is reported and the others go on. Runs on `box-office.queue`.
 */
final class CheckFollowUpStatusJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct()
    {
        $connection = config('box-office.queue.connection');
        $queue = config('box-office.queue.queue');

        if (is_string($connection) && $connection !== '') {
            $this->onConnection($connection);
        }

        if (is_string($queue) && $queue !== '') {
            $this->onQueue($queue);
        }
    }

    public function handle(CheckFollowUpStatusAction $check): void
    {
        if (! app(PackageRegistry::class)->get('box-office')->active('follow-up-status')) {
            return;
        }

        $candidates = FollowUpModel::query()
            ->whereIn('state', [FollowUpState::Unknown, FollowUpState::Delivered])
            ->where(static function (Builder $query): void {
                $query->whereNull('reconciliation')->orWhereIn('reconciliation', Reconciliation::open());
            });

        foreach ($candidates->lazyById() as $followUp) {
            if (! $check->isDue($followUp)) {
                continue;
            }

            try {
                $check->execute($followUp);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
