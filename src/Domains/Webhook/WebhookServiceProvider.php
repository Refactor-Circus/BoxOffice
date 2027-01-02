<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook;

use Illuminate\Support\Facades\Route;
use RefactorCircus\Keystone\Features\Features;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The webhook inbox's routes. The API routes (`gateway-events`) join the
 * package's authenticated group; the webhook routes themselves
 * (`box-office.webhooks.receive`, `box-office.webhooks.tokens`) sit outside
 * it, under `box-office.webhooks.prefix` with only
 * `box-office.webhooks.middleware`, because gateways do not sign in: their
 * signatures are checked instead. The webhook routes load only while
 * `box-office.webhooks.enabled` is strictly `true`; with Pennant they always
 * load and answer 404 while the `box-office.webhooks` flag is off.
 */
class WebhookServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadApiRoutesFrom(__DIR__.'/routes.php');
        $this->loadWebhookRoutes();
    }

    private function loadWebhookRoutes(): void
    {
        $features = $this->app->make(Features::class);

        if (! $features->registers('box-office.webhooks') || $this->routesAreCached()) {
            return;
        }

        $prefix = config('box-office.webhooks.prefix');
        $middleware = config('box-office.webhooks.middleware');

        Route::prefix(is_string($prefix) && $prefix !== '' ? $prefix : 'box-office/webhooks')
            ->middleware($features->guard(is_array($middleware) ? array_filter($middleware, is_string(...)) : [], ['box-office.webhooks']))
            ->name('box-office.webhooks.')
            ->group(__DIR__.'/webhook-routes.php');
    }
}
