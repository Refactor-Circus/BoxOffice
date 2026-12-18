<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RefactorCircus\BoxOffice\Domains\FollowUp\Actions\DeliverFollowUpAction;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;

/**
 * Deliver one follow-up (AC 52) on the queue connection and queue of
 * `box-office.queue`. It carries only the follow-up's id and is tried
 * once: the delivery records its own outcome, and a worker that dies
 * mid-delivery leaves a lease that `ExpireFollowUpLeasesAction` turns into
 * `unknown`, never into a blind resend. A follow-up no longer `pending` is
 * left alone, so a duplicate job is harmless.
 */
final class DeliverFollowUpJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $followUpId)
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

    public function handle(DeliverFollowUpAction $deliver): void
    {
        $followUp = FollowUpModel::query()->find($this->followUpId);

        if ($followUp instanceof FollowUpModel) {
            $deliver->execute($followUp);
        }
    }
}
