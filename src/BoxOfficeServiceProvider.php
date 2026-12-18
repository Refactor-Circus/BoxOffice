<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\DomainServiceProvider;
use RefactorCircus\BoxOffice\Mcp\BoxOfficeServer;
use RefactorCircus\BoxOffice\Support\Approvals\ActionApprovals;
use RefactorCircus\BoxOffice\Support\Audit\BoxOfficeAudit;
use RefactorCircus\BoxOffice\Support\Authorization\BoxOfficeAbilities;
use RefactorCircus\BoxOffice\Support\Encryption\BlindIndex;
use RefactorCircus\BoxOffice\Support\Encryption\KeyRing;
use RefactorCircus\BoxOffice\Support\Problems\Problem;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

class BoxOfficeServiceProvider extends PackageServiceProvider
{
    /**
     * BoxOffice authorizes calls through the Gate unless an application
     * turns `box-office.authorization.enabled` off.
     */
    protected function definition(): Package
    {
        return Package::make('box-office', __NAMESPACE__)
            ->label('BoxOffice')
            ->server(BoxOfficeServer::class)
            ->authorization();
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/box-office.php', 'box-office');

        $this->registerPackage();

        $this->app->register(DomainServiceProvider::class);

        $this->app->singleton(BoxOffice::class);

        // Built from config on every resolve, so a key changed at runtime (a
        // test, a rotation) applies at once and nothing is held between
        // Octane requests.
        $this->app->bind(KeyRing::class, static fn (Application $app): KeyRing => KeyRing::fromConfig($app->make(Repository::class)));
        $this->app->bind(BlindIndex::class, static fn (Application $app): BlindIndex => $app->make(KeyRing::class)->blindIndex());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The abilities BoxOffice checks, for a role store to list and grant.
        BoxOfficeAbilities::define($this->app->make(Abilities::class));

        // Keen records BoxOffice's actions and serves its history; BoxOffice
        // decides how its records are named, what never reaches the log, and
        // who reads it.
        BoxOfficeAudit::register($this->app, $this->package());

        // Guardian's action approvals for the gated operations (D-14),
        // registered once every provider booted.
        $this->app->booted(static function (Application $app): void {
            $app->make(ActionApprovals::class)->register();
        });

        $this->registerPolicies();
        $this->registerMcpServer();
        $this->registerNotFoundResponses();
        $this->registerProblemResponses();

        $this->loadTranslationsFrom(__DIR__.'/../lang', 'box-office');

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/box-office.php' => config_path('box-office.php'),
        ], ['box-office', 'box-office-config']);

        $this->publishes([
            __DIR__.'/../lang' => $this->app->langPath('vendor/box-office'),
        ], ['box-office', 'box-office-lang']);

        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], ['box-office', 'box-office-migrations']);
    }

    /**
     * A failed validation on BoxOffice's own routes (named `box-office.`)
     * answers as an RFC 9457 problem document, `validation_error`, with the
     * messages under `errors` keyed by field, and a rate limit answers as
     * `rate_limited` (429) keeping its `Retry-After` and `X-RateLimit-*`
     * headers. BoxOffice's own exceptions render their problem documents
     * themselves (`BoxOfficeException`);
     * anything else, and every other route, keeps Laravel's rendering.
     * Applications that swap in their own exception handler keep theirs.
     */
    private function registerProblemResponses(): void
    {
        $prefix = $this->package()->key.'.';

        $this->callAfterResolving(ExceptionHandler::class, function (mixed $handler) use ($prefix): void {
            if (! $handler instanceof Handler) {
                return;
            }

            $handler->renderable(function (ValidationException $exception, Request $request) use ($prefix): ?JsonResponse {
                $name = $request->route()?->getName();

                if (! is_string($name) || ! str_starts_with($name, $prefix)) {
                    return null;
                }

                return Problem::fromValidation($exception)->toResponse();
            });

            $handler->renderable(function (ThrottleRequestsException $exception, Request $request) use ($prefix): ?JsonResponse {
                $name = $request->route()?->getName();

                if (! is_string($name) || ! str_starts_with($name, $prefix)) {
                    return null;
                }

                return Problem::make('rate_limited', 429, 'Too many requests; retry after the time in Retry-After.')->toResponse($request, $exception->getHeaders());
            });
        });
    }
}
