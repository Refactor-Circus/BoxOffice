<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Console\Commands;

use Closure;
use Illuminate\Console\Command;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\FollowUp\Actions\ExpireFollowUpLeasesAction;
use RefactorCircus\BoxOffice\Domains\FollowUp\Actions\ReportPaymentIssuesAction;
use RefactorCircus\BoxOffice\Domains\FollowUp\Services\FollowUps;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ExpirePaymentSessionsAction;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ResolveUnknownPaymentsAction;
use RefactorCircus\BoxOffice\Domains\Webhook\Actions\ReconcileUnmatchedTokenEventsAction;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Jobs\ProcessGatewayEventJob;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use Throwable;

/**
 * BoxOffice's sweep (AC 56), scheduled every five minutes without
 * overlapping: requeue gateway events still `pending` (older than two
 * minutes, so fresh ones are not queued twice), resolve unknown payments,
 * expire follow-up leases, report issues, dispatch pending follow-ups
 * (older than two minutes), expire payment sessions, and hand unmatched
 * token events to reconciliation. A step that throws is reported and the
 * others still run; the command then exits with a failure.
 */
final class DispatchPendingCommand extends Command
{
    /**
     * How long a pending event or follow-up is left to its own dispatch
     * before the sweep queues it again.
     */
    public const int REQUEUE_AFTER_MINUTES = 2;

    protected $signature = 'box-office:dispatch-pending';

    protected $description = 'Requeue pending BoxOffice work, resolve unknowns, expire leases and sessions, report issues';

    public function handle(): int
    {
        $before = Carbon::now()->subMinutes(self::REQUEUE_AFTER_MINUTES);
        $app = $this->laravel;

        // Each step resolves what it needs itself, so one that cannot even
        // be built fails alone.
        $steps = [
            'Gateway events requeued' => fn (): int => $this->requeueEvents($before),
            'Unknown payments resolved' => static fn (): int => $app->make(ResolveUnknownPaymentsAction::class)->execute(),
            'Follow-up leases expired' => static fn (): int => $app->make(ExpireFollowUpLeasesAction::class)->execute(),
            'Issues reported' => static fn (): int => $app->make(ReportPaymentIssuesAction::class)->execute(),
            'Follow-ups dispatched' => static fn (): int => $app->make(FollowUps::class)->dispatchPending($before),
            'Payment sessions expired' => static fn (): int => $app->make(ExpirePaymentSessionsAction::class)->execute(),
            'Token events sent to reconciliation' => static fn (): int => $app->make(ReconcileUnmatchedTokenEventsAction::class)->execute(),
        ];

        $failed = false;

        foreach ($steps as $label => $step) {
            $failed = ! $this->runStep($label, $step) || $failed;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  Closure(): int  $step
     */
    private function runStep(string $label, Closure $step): bool
    {
        try {
            $this->components->twoColumnDetail($label, (string) $step());

            return true;
        } catch (Throwable $exception) {
            report($exception);
            $this->components->twoColumnDetail($label, '<fg=red>failed</>');

            return false;
        }
    }

    private function requeueEvents(Carbon $before): int
    {
        $dispatcher = $this->laravel->make(Dispatcher::class);
        $queued = 0;

        $events = GatewayEventModel::query()
            ->where('status', EventStatus::Pending)
            ->where('created_at', '<=', $before)
            ->select('id');

        foreach ($events->lazyById() as $event) {
            try {
                $dispatcher->dispatch(new ProcessGatewayEventJob($event->id));
                $queued++;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $queued;
    }
}
