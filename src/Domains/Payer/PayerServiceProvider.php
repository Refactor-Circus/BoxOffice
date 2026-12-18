<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payer;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\BillingAddressResolver;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\PayerResolver;
use RefactorCircus\BoxOffice\Domains\Payer\Services\DefaultBillingAddressResolver;
use RefactorCircus\BoxOffice\Domains\Payer\Services\DefaultPayerResolver;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * Who pays, and the address on file: the host's classes from
 * `box-office.resolvers.payer` and `box-office.resolvers.billing_address`,
 * or the package's defaults. Bound scoped (Octane), so a resolver may hold
 * the request it answers for.
 */
class PayerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(PayerResolver::class, static fn (Application $app): PayerResolver => self::resolve($app, 'payer', PayerResolver::class, DefaultPayerResolver::class));
        $this->app->scoped(BillingAddressResolver::class, static fn (Application $app): BillingAddressResolver => self::resolve($app, 'billing_address', BillingAddressResolver::class, DefaultBillingAddressResolver::class));
    }

    /**
     * The configured class for a resolver, or the default.
     *
     * @template TContract of object
     *
     * @param  class-string<TContract>  $contract
     * @param  class-string<TContract>  $default
     * @return TContract
     */
    private static function resolve(Application $app, string $key, string $contract, string $default): object
    {
        $class = $app->make(Repository::class)->get('box-office.resolvers.'.$key);
        $resolver = $app->make(is_string($class) && is_subclass_of($class, $contract) ? $class : $default);

        return $resolver instanceof $contract ? $resolver : $app->make($default);
    }
}
