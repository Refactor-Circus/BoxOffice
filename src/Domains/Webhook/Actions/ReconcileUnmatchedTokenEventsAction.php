<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Actions;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Events\UnmatchedTokenEventsReconciledActionEvent;
use RefactorCircus\BoxOffice\Domains\Webhook\Events\UnmatchedTokenEventsReconcilingActionEvent;
use RefactorCircus\BoxOffice\Domains\Webhook\Events\UnmatchedTokenEventsReconcilingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Hand token events nobody claimed to an operator (AC 38): a token event
 * still `unmatched` `box-office.tokens.reconciliation_hours` (24) after it
 * arrived becomes `requires_reconciliation`. Until then a token that
 * arrives later (a setup finishing, say) can still be matched by a replay.
 * Returns how many events were marked.
 */
final class ReconcileUnmatchedTokenEventsAction extends Action
{
    public function __construct(private readonly Repository $config) {}

    protected function handle(?CarbonInterface $now = null): int
    {
        $before = ($now ?? Carbon::now())->copy()->subHours($this->reconciliationHours());

        UnmatchedTokenEventsReconcilingActionEvent::dispatch($before);

        try {
            $count = $this->perform($before);
        } catch (Throwable $exception) {
            UnmatchedTokenEventsReconcilingFailedActionEvent::dispatch($exception, $before);

            throw $exception;
        }

        UnmatchedTokenEventsReconciledActionEvent::dispatch($count);

        return $count;
    }

    private function perform(CarbonInterface $before): int
    {
        return Tables::db()->transaction(fn (): int => GatewayEventModel::query()
            ->where('category', EventCategory::Token->value)
            ->where('status', EventStatus::Unmatched->value)
            ->where('created_at', '<=', $before)
            ->update(['status' => EventStatus::RequiresReconciliation->value]));
    }

    private function reconciliationHours(): int
    {
        $hours = $this->config->get('box-office.tokens.reconciliation_hours', 24);

        return is_numeric($hours) ? max(1, (int) $hours) : 24;
    }
}
