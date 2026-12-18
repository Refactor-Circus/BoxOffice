<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use RefactorCircus\BoxOffice\BoxOfficeServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            BoxOfficeServiceProvider::class,
        ];
    }
}
