<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains;

use Illuminate\Support\ServiceProvider;
use RefactorCircus\BoxOffice\Domains\FollowUp\FollowUpServiceProvider;
use RefactorCircus\BoxOffice\Domains\Gateway\GatewayServiceProvider;
use RefactorCircus\BoxOffice\Domains\Idempotency\IdempotencyServiceProvider;
use RefactorCircus\BoxOffice\Domains\Method\MethodServiceProvider;
use RefactorCircus\BoxOffice\Domains\Payable\PayableServiceProvider;
use RefactorCircus\BoxOffice\Domains\Payer\PayerServiceProvider;
use RefactorCircus\BoxOffice\Domains\Payment\PaymentServiceProvider;
use RefactorCircus\BoxOffice\Domains\Webhook\WebhookServiceProvider;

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
        PayerServiceProvider::class,
        PayableServiceProvider::class,
        PaymentServiceProvider::class,
        MethodServiceProvider::class,
        FollowUpServiceProvider::class,
        WebhookServiceProvider::class,
    ];

    public function register(): void
    {
        foreach ($this->providers as $provider) {
            $this->app->register($provider);
        }
    }
}
