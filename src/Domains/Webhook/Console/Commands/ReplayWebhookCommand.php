<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Webhook\Actions\ReplayGatewayEventAction;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use Throwable;

/**
 * Process a stored gateway event again (AC 46): one that `failed`, was
 * `unmatched`, `requires_reconciliation` or a `mismatch`; any status with
 * `--force`. A pruned payload cannot be replayed.
 */
final class ReplayWebhookCommand extends Command
{
    protected $signature = 'box-office:webhooks:replay
        {event : The gateway event\'s public id (evt_...)}
        {--force : Replay it whatever its status}';

    protected $description = 'Process a stored BoxOffice gateway event again';

    public function handle(ReplayGatewayEventAction $replay): int
    {
        $event = GatewayEventModel::query()->where('public_id', $this->text('event'))->first();

        if (! $event instanceof GatewayEventModel) {
            $this->components->error(sprintf('No gateway event [%s].', $this->text('event')));

            return self::FAILURE;
        }

        try {
            $event = $replay->execute($event, (bool) $this->option('force'));
        } catch (ValidationException $exception) {
            $this->components->error(implode(' ', $exception->validator->errors()->all()));

            return self::FAILURE;
        } catch (Throwable $exception) {
            report($exception);
            $event->refresh();
        }

        $this->components->twoColumnDetail('Event', $event->public_id);
        $this->components->twoColumnDetail('Status', $event->status->value);
        $this->components->twoColumnDetail('Error', $event->error_code ?? '-');

        return $event->status->value === 'failed' ? self::FAILURE : self::SUCCESS;
    }

    private function text(string $argument): string
    {
        $value = $this->argument($argument);

        return is_string($value) ? $value : '';
    }
}
