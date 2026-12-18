<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp;

use Illuminate\Contracts\Bus\Dispatcher;
use RefactorCircus\BoxOffice\Domains\FollowUp\Jobs\DeliverFollowUpJob;
use RefactorCircus\BoxOffice\Domains\FollowUp\Services\FollowUps;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The follow-up registry and outbox. A singleton: it reads the handlers
 * from config on each call and holds only the dispatcher the package sets
 * at boot, so nothing request-specific survives between Octane requests.
 *
 * New follow-ups go to the queue as one `DeliverFollowUpJob` each, once the
 * transaction that wrote them commits. The `follow-ups` route is the
 * operators' read of them.
 */
class FollowUpServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FollowUps::class);
    }

    public function boot(): void
    {
        $this->loadApiRoutesFrom(__DIR__.'/routes.php');

        $this->app->make(FollowUps::class)->dispatchUsing(static function (array $ids): void {
            // The current container's dispatcher (Octane runs a copy per request).
            $dispatcher = app(Dispatcher::class);

            foreach ($ids as $id) {
                $dispatcher->dispatch(new DeliverFollowUpJob($id));
            }
        });
    }
}
