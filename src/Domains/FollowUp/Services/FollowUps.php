<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Services;

use Carbon\CarbonInterface;
use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Str;
use LogicException;
use RefactorCircus\BoxOffice\Domains\FollowUp\Contracts\FollowUp;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Transactions;

/**
 * The follow-up handlers from `box-office.follow_ups.handlers` (name =>
 * class; a class listed without a name is named after its class, snake
 * case), and the outbox that schedules them.
 *
 * `scheduleFor()` runs inside the transaction that secures a payment: it
 * writes one `pending` row per applicable handler (one per payment and
 * name) and, once that transaction commits, hands the new rows' ids to the
 * dispatcher set with `dispatchUsing()` (the queued delivery job). Nothing
 * is handed over when the transaction rolls back.
 */
final class FollowUps
{
    /**
     * @var (Closure(list<int>): void)|null
     */
    private ?Closure $dispatcher = null;

    public function __construct(
        private readonly Container $container,
        private readonly Repository $config,
    ) {}

    /**
     * @return array<string, class-string<FollowUp>>
     */
    public function handlers(): array
    {
        $configured = $this->config->get('box-office.follow_ups.handlers');
        $handlers = [];

        foreach (is_array($configured) ? $configured : [] as $name => $class) {
            if (! is_string($class) || ! is_subclass_of($class, FollowUp::class)) {
                continue;
            }

            $handlers[is_string($name) ? $name : Str::snake(class_basename($class))] = $class;
        }

        return $handlers;
    }

    /**
     * Whether a handler is registered under the name.
     */
    public function has(string $name): bool
    {
        return array_key_exists($name, $this->handlers());
    }

    public function handler(string $name): FollowUp
    {
        $class = $this->handlers()[$name] ?? throw new LogicException(sprintf('No follow-up handler is named [%s].', $name));
        $handler = $this->container->make($class);

        return $handler instanceof FollowUp ? $handler : throw new LogicException(sprintf('The follow-up [%s] does not implement FollowUp.', $name));
    }

    /**
     * Write the payment's follow-up rows, inside the caller's transaction,
     * and dispatch the new ones after it commits.
     */
    public function scheduleFor(PaymentModel $payment): void
    {
        $created = [];

        foreach (array_keys($this->handlers()) as $name) {
            if (! $this->handler($name)->appliesTo($payment)) {
                continue;
            }

            $followUp = FollowUpModel::query()->firstOrCreate(
                ['payment_id' => $payment->id, 'name' => $name],
                ['state' => FollowUpState::Pending, 'attempts' => 0, 'status_attempts' => 0],
            );

            if ($followUp->wasRecentlyCreated) {
                $created[] = $followUp->id;
            }
        }

        $this->dispatchAfterCommit($created);
    }

    /**
     * Hand follow-ups to their delivery once the open transaction commits
     * (at once when none is open).
     *
     * @param  list<int>  $ids
     */
    public function dispatchAfterCommit(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        Transactions::afterCommit(function () use ($ids): void {
            $this->dispatch($ids);
        });
    }

    /**
     * Hand every `pending` follow-up unchanged since before `$before` to its
     * delivery (`box-office:dispatch-pending`): retries, parked ones, and
     * any whose dispatch after commit was lost. Fresher ones were just
     * dispatched. Returns how many were handed over.
     */
    public function dispatchPending(CarbonInterface $before): int
    {
        $ids = array_values(array_map(intval(...), FollowUpModel::query()
            ->where('state', FollowUpState::Pending)
            ->where('updated_at', '<=', $before)
            ->orderBy('id')
            ->pluck('id')
            ->all()));

        $this->dispatch($ids);

        return count($ids);
    }

    /**
     * What hands new follow-up ids to their delivery, after commit; null
     * hands them to nothing (they wait for the schedule).
     *
     * @param  (Closure(list<int>): void)|null  $dispatcher
     */
    public function dispatchUsing(?Closure $dispatcher): void
    {
        $this->dispatcher = $dispatcher;
    }

    /**
     * @param  list<int>  $ids
     */
    private function dispatch(array $ids): void
    {
        $dispatcher = $this->dispatcher;

        if ($dispatcher !== null && $ids !== []) {
            rescue(static function () use ($dispatcher, $ids): void {
                $dispatcher($ids);
            });
        }
    }
}
