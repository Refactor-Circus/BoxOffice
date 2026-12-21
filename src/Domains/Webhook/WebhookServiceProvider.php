<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook;

use Illuminate\Support\Facades\Route;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The webhook inbox's routes. The API routes (`gateway-events`) join the
 * package's authenticated group; the webhook routes themselves
 * (`box-office.webhooks.receive`, `box-office.webhooks.tokens`) sit outside
 * it, under `box-office.webhooks.prefix` with only
 * `box-office.webhooks.middleware`, because gateways do not sign in: their
 * signatures are checked instead. The webhook routes load only while
 * `box-office.webhooks.enabled` is strictly `true`.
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
        if (config('box-office.webhooks.enabled') !== true || $this->routesAreCached()) {
            return;
        }

        $prefix = config('box-office.webhooks.prefix');
        $middleware = config('box-office.webhooks.middleware');

        Route::prefix(is_string($prefix) && $prefix !== '' ? $prefix : 'box-office/webhooks')
            ->middleware(is_array($middleware) ? array_values(array_filter($middleware, is_string(...))) : [])
            ->name('box-office.webhooks.')
            ->group(__DIR__.'/webhook-routes.php');
    }
}
