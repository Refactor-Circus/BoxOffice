<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;
use RefactorCircus\Keystone\Testing\Arch;

const BOX_OFFICE_DOMAINS = __DIR__.'/../src/Domains';

arch()->preset()->php();

arch()->preset()->security();

arch('it will not use dd(), ddd(), env(), or exit()')
    ->expect(['dd', 'ddd', 'env', 'exit'])
    ->each->not->toBeUsed();

arch('the package source declares strict types')
    ->expect('RefactorCircus\BoxOffice')
    ->toUseStrictTypes();

arch()->preset()->refactorCircus();

arch('domain models are named for their entity and end in Model')
    ->expect(array_map(
        fn (string $domain): string => 'RefactorCircus\\BoxOffice\\Domains\\'.basename($domain).'\Models',
        (array) glob(BOX_OFFICE_DOMAINS.'/*/Models', GLOB_ONLYDIR),
    ))
    ->toHaveSuffix('Model');

arch('every model has a policy in the config')
    ->expect(fn (): array => Arch::modelsWithoutPolicies(
        Arch::domainClasses('RefactorCircus\BoxOffice', BOX_OFFICE_DOMAINS, 'Models'),
        (require __DIR__.'/../config/box-office.php')['policies'],
    ))
    ->toBeEmpty();

arch('every model fires an event for every lifecycle hook')
    ->expect(fn (): array => Arch::modelEventGaps(Arch::domainClasses('RefactorCircus\BoxOffice', BOX_OFFICE_DOMAINS, 'Models')))
    ->toBeEmpty();

arch('tables are named through Tables, never as literals')
    ->expect(fn (): array => Arch::literalTableNames(
        [...array_values(array_filter(
            array_map(fn (SplFileInfo $file): string => $file->getPathname(), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../src', FilesystemIterator::SKIP_DOTS)))),
            fn (string $path): bool => str_ends_with($path, '.php') && ! str_ends_with($path, 'Support/Tables.php'),
        )), ...(array) glob(__DIR__.'/../database/migrations/*.php')],
        array_values(Tables::DEFAULTS),
    ))
    ->toBeEmpty();

arch('the package reaches its tables through Tables::db(), never the default connection')
    ->expect(fn (): array => Arch::defaultConnectionUses([
        BOX_OFFICE_DOMAINS.'/*/*/*.php',
        __DIR__.'/../src/Support/*.php',
        __DIR__.'/../src/Support/*/*.php',
    ]))
    ->toBeEmpty();

arch('domain models are final')
    ->expect(Arch::domainNamespaces('RefactorCircus\BoxOffice', BOX_OFFICE_DOMAINS, 'Models'))
    ->classes()
    ->toBeFinal();

arch('lifecycle events are final and carry their model')
    ->expect(Arch::domainNamespaces('RefactorCircus\BoxOffice', BOX_OFFICE_DOMAINS, 'Events'))
    ->classes()
    ->toBeFinal()
    ->toImplement(ModelLifecycleEvent::class);

arch('exceptions descend from BoxOfficeException')
    ->expect('RefactorCircus\BoxOffice\Exceptions')
    ->classes()
    ->toExtend(BoxOfficeException::class)
    ->ignoring(BoxOfficeException::class);
