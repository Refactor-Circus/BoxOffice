<?php

declare(strict_types=1);

use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/*
 * The events Spotlight tracks for BoxOffice when it is installed. Nothing here
 * needs Spotlight: BoxOffice only names them.
 */

it('names finished action events of its own, each once', function (): void {
    $events = (array) config('box-office.spotlight.events');

    expect($events)->not->toBeEmpty()
        ->and(array_unique($events))->toHaveCount(count($events));

    foreach ($events as $class => $name) {
        expect(is_subclass_of((string) $class, ActionFinishedEvent::class))->toBeTrue("{$class} is not a finished action event.")
            ->and(app(PackageRegistry::class)->for((string) $class)?->key)->toBe('box-office')
            ->and($name)->toBeString()->not->toBe('');
    }
});

it('is tracked until it is switched off', function (): void {
    $package = app(PackageRegistry::class)->get('box-office');

    expect($package->declares('spotlight'))->toBeTrue()
        ->and($package->active('spotlight'))->toBeTrue();

    config()->set('box-office.spotlight.enabled', false);

    expect($package->active('spotlight'))->toBeFalse();
});
