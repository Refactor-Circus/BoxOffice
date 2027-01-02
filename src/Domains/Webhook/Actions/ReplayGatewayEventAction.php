<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Actions;

use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Events\GatewayEventReplayedActionEvent;
use RefactorCircus\BoxOffice\Domains\Webhook\Events\GatewayEventReplayingActionEvent;
use RefactorCircus\BoxOffice\Domains\Webhook\Events\GatewayEventReplayingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Process a stored gateway event again (AC 46): `POST
 * gateway-events/{event}/replay` and `box-office:webhooks:replay`.
 *
 * Only an event that did not apply is replayed: `failed`, `unmatched`
 * (including one aged to `requires_reconciliation`) or `mismatch`, for
 * when the record it names now exists or the cause was fixed. `force`
 * replays an event in any status; the record actions treat what was
 * already applied as a repeat, so this is safe. An event whose payload was
 * pruned cannot be replayed. Refusals are a `ValidationException` under
 * `event`.
 *
 * The event goes back to `pending` and is processed at once; a failure is
 * reported and the event returned `failed` rather than thrown.
 */
final class ReplayGatewayEventAction extends Action
{
    /**
     * The statuses replayed without `force`.
     *
     * @var list<EventStatus>
     */
    public const array REPLAYABLE = [
        EventStatus::Failed,
        EventStatus::Unmatched,
        EventStatus::RequiresReconciliation,
        EventStatus::Mismatch,
    ];

    public function __construct(private readonly ProcessGatewayEventAction $process) {}

    /**
     * @throws ValidationException
     */
    protected function handle(GatewayEventModel $event, bool $force = false): GatewayEventModel
    {
        $announced = [$event->public_id, $force];

        GatewayEventReplayingActionEvent::dispatch(...$announced);

        try {
            $event = $this->perform($event, $force);
        } catch (Throwable $exception) {
            GatewayEventReplayingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        GatewayEventReplayedActionEvent::dispatch($event);

        return $event;
    }

    private function perform(GatewayEventModel $event, bool $force): GatewayEventModel
    {
        $reset = Tables::db()->transaction(function () use ($event, $force): GatewayEventModel {
            $locked = GatewayEventModel::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            if ($locked->getRawOriginal('payload') === null) {
                throw ValidationException::withMessages(['event' => 'The event\'s payload was pruned, so it cannot be replayed.']);
            }

            if (! $force && ! in_array($locked->status, self::REPLAYABLE, true)) {
                throw ValidationException::withMessages(['event' => sprintf('A %s event is not replayed; only failed, unmatched and mismatched events are, unless forced.', $locked->status->value)]);
            }

            $locked->status = EventStatus::Pending;
            $locked->error_code = null;
            $locked->save();

            return $locked;
        });

        try {
            $this->process->execute($reset);
        } catch (Throwable $exception) {
            report($exception);
        }

        // The caller's model sees what was recorded.
        $event->setRawAttributes($reset->getAttributes(), true);

        return $event;
    }
}
