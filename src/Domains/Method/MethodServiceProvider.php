<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use RefactorCircus\BoxOffice\Domains\Method\Contracts\MethodRemovalGuard;
use RefactorCircus\BoxOffice\Domains\Method\Services\AllowMethodRemoval;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The payment method routes, and whether a payer may remove a method: the
 * host's `box-office.resolvers.method_removal`, or `AllowMethodRemoval`,
 * bound scoped (Octane).
 */
class MethodServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(MethodRemovalGuard::class, static function (Application $app): MethodRemovalGuard {
            $class = $app->make(Repository::class)->get('box-office.resolvers.method_removal');
            $guard = is_string($class) && is_subclass_of($class, MethodRemovalGuard::class) ? $app->make($class) : null;

            return $guard instanceof MethodRemovalGuard ? $guard : $app->make(AllowMethodRemoval::class);
        });
    }

    public function boot(): void
    {
        $this->loadApiRoutesFrom(__DIR__.'/routes.php');
    }
}
