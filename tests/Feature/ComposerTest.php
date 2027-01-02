<?php

declare(strict_types=1);

/**
 * One top-level section of BoxOffice's composer.json.
 *
 * @return array<array-key, mixed>
 */
function boxOfficeComposer(string $key): array
{
    /** @var array<string, mixed> $composer */
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, flags: JSON_THROW_ON_ERROR);

    $section = $composer[$key] ?? [];

    expect($section)->toBeArray();

    /** @var array<array-key, mixed> $section */
    return $section;
}

/**
 * The suite packages a section lists, sorted.
 *
 * @return array<array-key, mixed>
 */
function boxOfficeSuitePackages(string $section): array
{
    $suite = array_filter(
        boxOfficeComposer($section),
        fn (int|string $package): bool => str_starts_with((string) $package, 'refactor-circus/'),
        ARRAY_FILTER_USE_KEY,
    );

    ksort($suite);

    return $suite;
}

it('requires exactly Guardian 4, Keen 4 and Keystone 4 among the suite packages (AC 3)', function (): void {
    $suite = boxOfficeSuitePackages('require');

    expect(array_keys($suite))->toBe(['refactor-circus/guardian', 'refactor-circus/keen', 'refactor-circus/keystone'])
        ->and($suite['refactor-circus/guardian'])->toBe('^4.0')
        ->and($suite['refactor-circus/keen'])->toBe('^4.1')
        ->and($suite['refactor-circus/keystone'])->toBe('^4.1');
});

it('installs Roster 4 and Impex 4 for development only', function (string $package): void {
    expect(boxOfficeComposer('require-dev')[$package] ?? null)->toBe('^4.0')
        ->and(boxOfficeComposer('require'))->not->toHaveKey($package);
})->with(['refactor-circus/roster', 'refactor-circus/impex']);

it('names neither Polycart, Spotlight, Atrium, Cortex nor PennantPlus in any dependency list', function (string $section): void {
    expect(boxOfficeComposer($section))
        ->not->toHaveKey('refactor-circus/polycart')
        ->not->toHaveKey('refactor-circus/spotlight')
        ->not->toHaveKey('refactor-circus/atrium')
        ->not->toHaveKey('refactor-circus/cortex')
        ->not->toHaveKey('refactor-circus/pennantplus');
})->with(['require', 'require-dev', 'suggest', 'conflict']);

it('installs Pennant for its own tests only', function (): void {
    expect(boxOfficeComposer('require-dev'))->toHaveKey('laravel/pennant')
        ->and(boxOfficeComposer('require'))->not->toHaveKey('laravel/pennant');
});

it('declares its Atrium module in extra.atrium (AC 14)', function (): void {
    expect(boxOfficeComposer('extra'))->toHaveKey('atrium')
        ->and(boxOfficeComposer('extra')['atrium'])->toBe([
            'key' => 'box-office',
            'scripts' => ['dist/atrium/atrium.js'],
            'styles' => ['dist/atrium/atrium.css'],
            'integration' => 'dist/atrium/integration.json',
        ]);
});

it('installs Scramble for development only', function (): void {
    expect(boxOfficeComposer('require-dev'))->toHaveKey('dedoc/scramble')
        ->and(boxOfficeComposer('require'))->not->toHaveKey('dedoc/scramble');
});

it('regenerates openapi.json in openapi:generate, and the TypeScript client in client:generate', function (): void {
    $scripts = boxOfficeComposer('scripts');

    expect((array) $scripts['client:generate'])->toContain('@php bin/client-stamp.php')
        ->and((array) $scripts['openapi:generate'])->toBe(['@php vendor/bin/testbench workbench:openapi openapi.json'])
        ->and((array) $scripts['test'])->toBe(['@analyse', '@lint:check', '@test:types', '@test:unit']);
});

it('aliases dev-main to 0.1.x-dev', function (): void {
    expect(boxOfficeComposer('extra')['branch-alias'] ?? null)->toBe(['dev-main' => '0.1.x-dev']);
});
