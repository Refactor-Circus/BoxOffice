<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice;

use Illuminate\Support\ServiceProvider;
use RefactorCircus\BoxOffice\Console\Commands\BoxOfficeCommand;

class BoxOfficeServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/box-office.php', 'box-office');

        $this->app->singleton(BoxOffice::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {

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

        $this->commands([
            BoxOfficeCommand::class,
        ]);
    }
}
