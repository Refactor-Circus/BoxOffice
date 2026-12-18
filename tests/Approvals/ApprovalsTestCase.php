<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Approvals;

use RefactorCircus\BoxOffice\Tests\TestCase;
use RefactorCircus\Guardian\GuardianServiceProvider;
use RefactorCircus\Guardian\Support\Integration;

/**
 * BoxOffice with Guardian booted beside it and the approval gate on
 * (`box-office.guardian.enabled`), as a host that installed both runs it.
 * Guardian runs without Roster, which BoxOffice does not need.
 */
abstract class ApprovalsTestCase extends TestCase
{
    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), GuardianServiceProvider::class];
    }

    /**
     * Guardian decides whether it is Keystone's role store while providers
     * register, before `defineEnvironment()`. BoxOffice's tests grant
     * abilities through Keystone's fake permissions, so it is not.
     */
    protected function resolveApplicationConfiguration($app): void
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('guardian.role_store.bind', false);
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('cache.default', 'array');
        $app['config']->set('box-office.guardian.enabled', true);
        // Each test's in-memory tables go, rows and all.
        $app['config']->set('guardian.migrations.force_rollback', true);

        // Guardian without Roster: the bound Integration reports it missing.
        $app->instance(Integration::class, new Integration(fn (string $class): bool => false));
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();

        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/vendor/refactor-circus/guardian/database/migrations');
    }
}
