<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\BoxOffice;

it('resolves the singleton', function () {
    expect(app(BoxOffice::class))->toBeInstanceOf(BoxOffice::class);
});

it('returns the same instance from the container', function () {
    expect(app(BoxOffice::class))->toBe(app(BoxOffice::class));
});

it('merges the package config', function () {
    expect(config('box-office.placeholder'))->toBe('default');
});

it('loads the package translations', function () {
    expect(trans('box-office::messages.placeholder'))->toBe('BoxOffice placeholder translation.');
});

it('registers the artisan command', function () {
    $this->artisan('box-office:placeholder')
        ->expectsOutputToContain('BoxOffice placeholder command executed.')
        ->assertSuccessful();
});
