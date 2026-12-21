<?php

namespace Workbench\App\Providers;

use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Routing\Route;
use Illuminate\Support\ServiceProvider;
use Workbench\App\Console\Commands\ExportOpenApiCommand;
use Workbench\App\Models\User;

/**
 * The workbench: BoxOffice on the workbench User, with the one Scramble
 * configuration `workbench:openapi` exports openapi.json with (`composer
 * openapi:generate`). Nothing in src/ knows about Scramble: it is a dev
 * dependency. What Scramble cannot infer is written by
 * Workbench\App\OpenApi\BoxOfficeOpenApi.
 */
class WorkbenchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config([
            'auth.providers.users.model' => User::class,

            // The OpenAPI document. Every value is fixed so the export is the
            // same on every machine and every run.
            'scramble.api_path' => 'box-office',
            'scramble.info.version' => '0.1.0',
            'scramble.info.description' => 'The JSON API and gateway webhooks of BoxOffice: payments, captures, voids, refunds, disputes, stored payment methods and the webhook inbox. Amounts are `{value, currency}` in ISO 4217 minor units; every POST and DELETE takes an `Idempotency-Key`; errors are RFC 9457 problem documents.',
            'scramble.ui.title' => 'BoxOffice',
            // Always generate: a cached document could be stale.
            'scramble.cache.store' => null,
        ]);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ExportOpenApiCommand::class]);
        }

        // Document BoxOffice's own `box-office.*` routes (the JSON API, Keen's
        // history route and the two webhook routes), each under its route
        // name as operationId.
        Scramble::configure()
            ->routes(fn (Route $route): bool => str_starts_with((string) $route->getName(), 'box-office.'))
            ->withOperationTransformers(function (Operation $operation, RouteInfo $routeInfo): void {
                $operation->setOperationId((string) $routeInfo->route->getName());
            });
    }
}
