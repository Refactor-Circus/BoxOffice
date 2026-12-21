<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Console\Commands;

use Illuminate\Console\Command;
use RefactorCircus\BoxOffice\Domains\Idempotency\Actions\PruneIdempotencyKeysAction;

/**
 * Delete idempotency keys past `box-office.idempotency.retention_hours`
 * (AC 15). Scheduled hourly. A record's own `request_key` keeps protecting
 * it once its key is gone.
 */
final class PruneIdempotencyKeysCommand extends Command
{
    protected $signature = 'box-office:idempotency:prune';

    protected $description = 'Delete BoxOffice idempotency keys past their retention';

    public function handle(PruneIdempotencyKeysAction $prune): int
    {
        $pruned = $prune->execute();

        $this->components->info(sprintf('Pruned %d idempotency %s.', $pruned, $pruned === 1 ? 'key' : 'keys'));

        return self::SUCCESS;
    }
}
