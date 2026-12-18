<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\ActorKey;
use RefactorCircus\BoxOffice\Domains\Payment\Services\PaymentReservations;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The payment routes, and the per-actor rate limits on paying
 * (`box-office.payments`: `box-office.limits.payments_per_minute`) and on
 * saving methods (`box-office.methods`: `methods_per_minute` and
 * `methods_per_hour`). Over a limit answers `429` with `Retry-After`.
 */
class PaymentServiceProvider extends ServiceProvider
{
    public const string PAYMENTS_LIMITER = 'box-office.payments';

    public const string METHODS_LIMITER = 'box-office.methods';

    public function register(): void
    {
        $this->app->scoped(PaymentReservations::class);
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
