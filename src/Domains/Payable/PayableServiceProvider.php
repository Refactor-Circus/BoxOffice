<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payable;

use RefactorCircus\BoxOffice\Domains\Payable\Services\PayableRegistry;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The payable registry (read from config per request, so scoped) and the
 * `payables/{type}` route.
 */
class PayableServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(PayableRegistry::class);
    }

    public function boot(): void
    {
        $this->loadApiRoutesFrom(__DIR__.'/routes.php');
    }
}
