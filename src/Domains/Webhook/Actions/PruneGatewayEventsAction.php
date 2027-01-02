<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Actions;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Events\GatewayEventsPrunedActionEvent;
use RefactorCircus\BoxOffice\Domains\Webhook\Events\GatewayEventsPruningActionEvent;
use RefactorCircus\BoxOffice\Domains\Webhook\Events\GatewayEventsPruningFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Clear the raw payload of gateway events stored more than
 * `box-office.webhooks.retention_days` (90) ago (AC 46,
 * `box-office:webhooks:prune`). The event rows stay, with their
 * references, amounts and outcome; only the encrypted notification goes.
 * Events still `pending` keep theirs, so nothing unprocessed is lost.
 * Returns how many payloads were cleared.
 */
final class PruneGatewayEventsAction extends Action
{
    public function __construct(private readonly Repository $config) {}

    protected function handle(?CarbonInterface $now = null): int
    {
        $before = ($now ?? Carbon::now())->copy()->subDays($this->retentionDays());

        GatewayEventsPruningActionEvent::dispatch($before);

        try {
            $pruned = $this->perform($before);
        } catch (Throwable $exception) {
            GatewayEventsPruningFailedActionEvent::dispatch($exception, $before);

            throw $exception;
        }

        GatewayEventsPrunedActionEvent::dispatch($pruned);

        return $pruned;
    }

    private function perform(CarbonInterface $before): int
    {
        return Tables::db()->transaction(fn (): int => GatewayEventModel::query()
            ->whereNotNull('payload')
            ->where('status', '!=', EventStatus::Pending->value)
            ->where('created_at', '<=', $before)
            ->update(['payload' => null]));
    }

    private function retentionDays(): int
    {
        $days = $this->config->get('box-office.webhooks.retention_days', 90);

        return is_numeric($days) ? max(1, (int) $days) : 90;
    }
}
