<?php

declare(strict_types=1);

namespace Workbench\App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Workbench\App\OpenApi\BoxOfficeOpenApi;

/**
 * Exports the OpenAPI document of BoxOffice's JSON API and webhook routes
 * (the `box-office.*` routes), the same on every run: Scramble reads model
 * columns when their tables exist, so the export always reads a fresh,
 * migrated in-memory SQLite database rather than the developer's workbench
 * database. WorkbenchServiceProvider fixes the server, the version and what
 * Scramble cannot infer (problem documents, the Idempotency-Key header,
 * approval answers, webhook bodies).
 *
 * `composer openapi:generate` runs it to write the committed openapi.json,
 * and tests/Feature/OpenApiTest.php runs it to check that file is current.
 */
final class ExportOpenApiCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'workbench:openapi {path=openapi.json : Where to write the document}';

    /**
     * @var string
     */
    protected $description = "Export the OpenAPI document of BoxOffice's JSON API and webhooks";

    public function handle(): int
    {
        config([
            'database.connections.openapi' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'database.default' => 'openapi',
        ]);

        DB::purge('openapi');

        // The package, workbench and Keen migrations testbench.yaml lists.
        $migrated = $this->callSilently('migrate', ['--database' => 'openapi', '--force' => true]);

        if ($migrated !== self::SUCCESS) {
            $this->components->error('The migrations failed.');

            return self::FAILURE;
        }

        $path = (string) $this->argument('path');

        if ($this->call('scramble:export', ['--path' => $path]) !== self::SUCCESS) {
            return self::FAILURE;
        }

        /** @var array<string, mixed> $document */
        $document = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        file_put_contents($path, json_encode(
            BoxOfficeOpenApi::transform($document, $this->routes()),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        )."\n");

        return self::SUCCESS;
    }

    /**
     * The `box-office.*` routes, by name.
     *
     * @return array<string, Route>
     */
    private function routes(): array
    {
        $routes = [];

        foreach (app(Router::class)->getRoutes()->getRoutes() as $route) {
            $name = (string) $route->getName();

            if (str_starts_with($name, 'box-office.')) {
                $routes[$name] = $route;
            }
        }

        return $routes;
    }
}
