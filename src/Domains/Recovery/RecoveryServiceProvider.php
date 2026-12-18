<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery;

use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The `recoveries` route: an operator read of the recovery runs. Running a
 * recovery stays a console command (`BoxOfficeServiceProvider` lists them).
 */
class RecoveryServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadApiRoutesFrom(__DIR__.'/routes.php');
    }
}
