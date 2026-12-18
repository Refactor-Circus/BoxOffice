<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RefactorCircus\BoxOffice\Domains\Webhook\Actions\ProcessGatewayEventAction;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;

/**
 * Process one stored gateway event (AC 44), on the queue connection and
 * queue of `box-office.queue`. It carries only the event's id; the event
 * itself (and its encrypted payload) stays in the table.
 *
 * Five tries, waiting 10, 30, 120 and 300 seconds between them. A try
 * that throws leaves the event `failed` with its error code; the next try
 * processes it again, and after the last it stays `failed` for
 * `box-office:webhooks:replay`. An event already processed is skipped, so
 * a duplicate job is harmless.
 */
final class ProcessGatewayEventJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30, 120, 300];

    public function __construct(public readonly int $eventId)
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

    public function handle(ProcessGatewayEventAction $process): void
    {
        $event = GatewayEventModel::query()->find($this->eventId);

        if ($event instanceof GatewayEventModel) {
            $process->execute($event);
        }
    }
}
