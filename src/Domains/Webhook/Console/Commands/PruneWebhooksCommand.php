<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Console\Commands;

use Illuminate\Console\Command;
use RefactorCircus\BoxOffice\Domains\Webhook\Actions\PruneGatewayEventsAction;

/**
 * Clear the raw payload of gateway events older than
 * `box-office.webhooks.retention_days` (AC 46), keeping the events.
 * Scheduled daily.
 */
final class PruneWebhooksCommand extends Command
{
    protected $signature = 'box-office:webhooks:prune';

    protected $description = 'Clear the raw payloads of old BoxOffice gateway events';

    public function handle(PruneGatewayEventsAction $prune): int
    {
        $pruned = $prune->execute();

        $this->components->info(sprintf('Cleared the payload of %d gateway %s.', $pruned, $pruned === 1 ? 'event' : 'events'));

        return self::SUCCESS;
    }
}
