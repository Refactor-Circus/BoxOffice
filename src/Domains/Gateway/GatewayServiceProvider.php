<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway;

use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RefusalMessages;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenRefusalMessages;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The gateway manager (config-level state, so a singleton) and the
 * shopper-safe refusal messages, which a host may rebind.
 */
class GatewayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GatewayManager::class);
        $this->app->bindIf(RefusalMessages::class, AdyenRefusalMessages::class);
    }
}
