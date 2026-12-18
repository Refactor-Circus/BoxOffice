<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency;

use Illuminate\Routing\Router;
use RefactorCircus\BoxOffice\Domains\Idempotency\Http\Middleware\RequireIdempotency;
use RefactorCircus\BoxOffice\Domains\Idempotency\Services\IdempotencyContext;
use RefactorCircus\Keystone\Support\ServiceProvider;

class IdempotencyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One per request or job (Octane-safe): it holds this request's key.
        $this->app->scoped(IdempotencyContext::class);
    }

    public function boot(): void
    {
        $this->app->make(Router::class)->aliasMiddleware(RequireIdempotency::ALIAS, RequireIdempotency::class);
    }
}
