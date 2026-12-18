<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains;

use Illuminate\Support\ServiceProvider;
use RefactorCircus\BoxOffice\Domains\Gateway\GatewayServiceProvider;
use RefactorCircus\BoxOffice\Domains\Idempotency\IdempotencyServiceProvider;

/**
 * Registers each domain's own service provider, in a loop, so a domain's
 * routes, bindings and listeners stay inside the domain.
 *
 * The domains are Gateway, Payer, Payable, Payment, Method, Webhook,
 * FollowUp, Idempotency and Recovery. A domain gets a provider once it has
 * wiring of its own (routes, bindings, listeners); until then it is not
 * listed here.
 */
class DomainServiceProvider extends ServiceProvider
{
    /**
     * The domain service providers.
     *
     * @var list<class-string<ServiceProvider>>
     */
    private array $providers = [
        GatewayServiceProvider::class,
        IdempotencyServiceProvider::class,
    ];

    public function register(): void
    {
        foreach ($this->providers as $provider) {
            $this->app->register($provider);
        }
    }
}
