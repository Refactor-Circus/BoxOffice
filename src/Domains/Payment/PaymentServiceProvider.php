<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\ActorKey;
use RefactorCircus\BoxOffice\Domains\Payment\Contracts\CancelAuthorizer;
use RefactorCircus\BoxOffice\Domains\Payment\Services\DefaultCancelAuthorizer;
use RefactorCircus\BoxOffice\Domains\Payment\Services\PaymentReservations;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The payment routes, and the per-actor rate limits on paying
 * (`box-office.payments`: `box-office.limits.payments_per_minute`) and on
 * saving methods (`box-office.methods`: `methods_per_minute` and
 * `methods_per_hour`). Over a limit answers `429` with `Retry-After`.
 * Who may void a payment beyond its policy is the host's
 * `box-office.resolvers.cancel_authorizer`, or `DefaultCancelAuthorizer`,
 * bound scoped (Octane).
 */
class PaymentServiceProvider extends ServiceProvider
{
    public const string PAYMENTS_LIMITER = 'box-office.payments';

    public const string METHODS_LIMITER = 'box-office.methods';

    public function register(): void
    {
        $this->app->scoped(PaymentReservations::class);
        $this->app->scoped(CancelAuthorizer::class, static function (Application $app): CancelAuthorizer {
            $class = $app->make(Repository::class)->get('box-office.resolvers.cancel_authorizer');
            $authorizer = is_string($class) && is_subclass_of($class, CancelAuthorizer::class) ? $app->make($class) : null;

            return $authorizer instanceof CancelAuthorizer ? $authorizer : $app->make(DefaultCancelAuthorizer::class);
        });
    }

    public function boot(): void
    {
        RateLimiter::for(self::PAYMENTS_LIMITER, static fn (Request $request): Limit => Limit::perMinute(self::limit('payments_per_minute', 10))
            ->by(self::PAYMENTS_LIMITER.':'.ActorKey::of($request->user())));

        RateLimiter::for(self::METHODS_LIMITER, static fn (Request $request): array => [
            Limit::perMinute(self::limit('methods_per_minute', 5))->by(self::METHODS_LIMITER.':minute:'.ActorKey::of($request->user())),
            Limit::perHour(self::limit('methods_per_hour', 20))->by(self::METHODS_LIMITER.':hour:'.ActorKey::of($request->user())),
        ]);

        $this->loadApiRoutesFrom(__DIR__.'/routes.php');
    }

    /**
     * A limit from `box-office.limits`, read when the request is limited.
     */
    private static function limit(string $key, int $default): int
    {
        $limit = config('box-office.limits.'.$key, $default);

        return is_numeric($limit) ? max(1, (int) $limit) : $default;
    }
}
