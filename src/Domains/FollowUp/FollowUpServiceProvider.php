<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp;

use RefactorCircus\BoxOffice\Domains\FollowUp\Services\FollowUps;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The follow-up registry and outbox. A singleton: it reads the handlers
 * from config on each call and holds only the dispatcher the package sets
 * at boot, so nothing request-specific survives between Octane requests.
 */
class FollowUpServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FollowUps::class);
    }
}
