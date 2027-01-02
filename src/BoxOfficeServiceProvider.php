<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\DomainServiceProvider;
use RefactorCircus\BoxOffice\Domains\FollowUp\Jobs\CheckFollowUpStatusJob;
use RefactorCircus\BoxOffice\Domains\Idempotency\Console\Commands\PruneIdempotencyKeysCommand;
use RefactorCircus\BoxOffice\Domains\Recovery\Console\Commands\DispatchPendingCommand;
use RefactorCircus\BoxOffice\Domains\Recovery\Console\Commands\InspectPaymentCommand;
use RefactorCircus\BoxOffice\Domains\Recovery\Console\Commands\RecoverCommand;
use RefactorCircus\BoxOffice\Domains\Recovery\Console\Commands\ReleaseClaimsCommand;
use RefactorCircus\BoxOffice\Domains\Recovery\Console\Commands\RotateEncryptionCommand;
use RefactorCircus\BoxOffice\Domains\Webhook\Console\Commands\ListWebhooksCommand;
use RefactorCircus\BoxOffice\Domains\Webhook\Console\Commands\PruneWebhooksCommand;
use RefactorCircus\BoxOffice\Domains\Webhook\Console\Commands\ReplayWebhookCommand;
use RefactorCircus\BoxOffice\Mcp\BoxOfficeServer;
use RefactorCircus\BoxOffice\Support\Approvals\ActionApprovals;
use RefactorCircus\BoxOffice\Support\Audit\BoxOfficeAudit;
use RefactorCircus\BoxOffice\Support\Authorization\BoxOfficeAbilities;
use RefactorCircus\BoxOffice\Support\Encryption\BlindIndex;
use RefactorCircus\BoxOffice\Support\Encryption\KeyRing;
use RefactorCircus\BoxOffice\Support\Problems\Problem;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Features\Features;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

class BoxOfficeServiceProvider extends PackageServiceProvider
{
    /**
     * The console commands (console only).
     *
     * @var list<class-string<Command>>
     */
    public const array COMMANDS = [
        DispatchPendingCommand::class,
        InspectPaymentCommand::class,
        RecoverCommand::class,
        ReleaseClaimsCommand::class,
        RotateEncryptionCommand::class,
        ListWebhooksCommand::class,
        ReplayWebhookCommand::class,
        PruneWebhooksCommand::class,
        PruneIdempotencyKeysCommand::class,
    ];

    /**
     * The package's key: its config file, route and ability prefix.
     */
    public const string KEY = 'box-office';

    /**
     * BoxOffice authorizes calls through the Gate unless an application
     * turns `box-office.authorization.enabled` off.
     */
    protected function definition(): Package
    {
        return Package::make(self::KEY, __NAMESPACE__)
            ->label('BoxOffice')
            ->server(BoxOfficeServer::class)
            ->authorization()
            ->feature('api', config: 'routes.enabled', default: true)
            ->feature('mcp', config: 'mcp.web.enabled', default: true)
            ->feature('history.api', config: 'keen.history.routes', default: false, strict: true)
            ->feature('history.mcp', config: 'keen.history.mcp', default: false, strict: true)
            ->feature('cortex', config: 'cortex.enabled', default: true, everyone: true)
            ->feature('webhooks', config: 'webhooks.enabled', default: false, everyone: true, strict: true)
            ->feature('cards', config: 'methods.card.enabled', default: true)
            ->feature('bank-accounts', config: 'methods.bank_account.enabled', default: true)
            ->feature('follow-up-status', config: 'follow_ups.status.enabled', default: false, everyone: true, strict: true)
            ->feature('mcp-writes', config: 'mcp.writes.enabled', default: false, strict: true)
            ->feature('keen', config: 'audit.enabled', default: true, everyone: true)
            ->feature('spotlight', config: 'spotlight.enabled', default: true);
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

        // Keen's history route, inside BoxOffice's own route group, while
        // `box-office.keen.history.routes` is true (Keen 4 serves no
        // package's history on its own).
        $this->loadApiRoutesFrom(static function (): void {
            BoxOfficeAudit::historyRoutes(self::KEY);
        });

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

        $this->commands(self::COMMANDS);

        $this->registerSchedule();
    }

    /**
     * BoxOffice's sweeps (AC 15, 53, 57), unless `box-office.schedule.enabled`
     * is false: `dispatch-pending` every five minutes without overlapping,
     * the idempotency prune hourly, the webhook payload prune daily, and the
     * follow-up status checks every five minutes while
     * `box-office.follow_ups.status.enabled` is true (with Pennant they are
     * always scheduled, and do nothing while the flag is off). Read when the
     * scheduler resolves, so the host's config applies.
     */
    private function registerSchedule(): void
    {
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule, Application $app): void {
            $config = $app->make(Repository::class);

            if ($config->get('box-office.schedule.enabled') === false) {
                return;
            }

            $schedule->command(DispatchPendingCommand::class)->everyFiveMinutes()->withoutOverlapping();
            $schedule->command(PruneIdempotencyKeysCommand::class)->hourly();
            $schedule->command(PruneWebhooksCommand::class)->daily();

            if ($app->make(Features::class)->registers('box-office.follow-up-status')) {
                $schedule->job(new CheckFollowUpStatusJob)->everyFiveMinutes()->name('box-office:follow-ups:check-status')->withoutOverlapping();
            }
        });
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
