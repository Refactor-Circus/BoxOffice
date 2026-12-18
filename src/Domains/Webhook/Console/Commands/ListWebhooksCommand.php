<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Webhook\Actions\ListGatewayEventsAction;
use RefactorCircus\BoxOffice\Domains\Webhook\Data\ListGatewayEventsData;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Resources\GatewayEventResource;

/**
 * List the webhook inbox, newest first (read-only), as
 * `GET gateway-events` does: by status, category and gateway.
 */
final class ListWebhooksCommand extends Command
{
    public const string READ_ONLY = 'Read-only: nothing was changed.';

    protected $signature = 'box-office:webhooks
        {--status= : Only events in this status (pending, processed, failed, unmatched, ...)}
        {--category= : Only events of this category (payment, capture, refund, ...)}
        {--gateway= : Only events from this gateway}
        {--per-page=25 : Events per page}
        {--page=1 : The page}';

    protected $description = 'List BoxOffice gateway events (read-only)';

    public function handle(ListGatewayEventsAction $list): int
    {
        try {
            $data = ListGatewayEventsData::from(array_filter([
                'status' => $this->option('status'),
                'category' => $this->option('category'),
                'gateway' => $this->option('gateway'),
                'per_page' => $this->option('per-page'),
                'page' => $this->option('page'),
            ], static fn (mixed $value): bool => $value !== null));
        } catch (ValidationException $exception) {
            $this->components->error(implode(' ', $exception->validator->errors()->all()));
            $this->line(self::READ_ONLY);

            return self::FAILURE;
        }

        $events = $list->execute($data);
        $rows = [];

        foreach ($events->items() as $event) {
            if (! $event instanceof GatewayEventModel) {
                continue;
            }

            $view = (new GatewayEventResource($event))->resolve();
            $amount = is_array($view['amount'] ?? null) ? $view['amount'] : null;

            $rows[] = [
                $view['id'] ?? '',
                $view['gateway'] ?? '',
                $view['category'] ?? '',
                $view['type'] ?? '',
                $view['status'] ?? '',
                $view['error_code'] ?? '-',
                $amount === null ? '-' : sprintf('%s %s', $amount['value'] ?? '', $amount['currency'] ?? ''),
                $view['created_at'] ?? '',
            ];
        }

        $this->table(['Id', 'Gateway', 'Category', 'Type', 'Status', 'Error', 'Amount', 'Received'], $rows);
        $this->line(sprintf('Page %d of %d (%d events).', $events->currentPage(), $events->lastPage(), $events->total()));
        $this->line(self::READ_ONLY);

        return self::SUCCESS;
    }
}
