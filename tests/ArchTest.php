<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;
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

arch('events are final')
    ->expect(Arch::domainNamespaces('RefactorCircus\BoxOffice', BOX_OFFICE_DOMAINS, 'Events'))
    ->classes()
    ->toBeFinal();

arch('every event is a lifecycle event or one half of an action pair')
    ->expect(fn (): array => array_values(array_filter(
        Arch::domainClasses('RefactorCircus\BoxOffice', BOX_OFFICE_DOMAINS, 'Events'),
        fn (string $event): bool => ! is_subclass_of($event, ModelLifecycleEvent::class)
            && ! is_subclass_of($event, ActionStartingEvent::class)
            && ! is_subclass_of($event, ActionFinishedEvent::class),
    )))
    ->toBeEmpty();

arch('actions are final')
    ->expect(Arch::domainNamespaces('RefactorCircus\BoxOffice', BOX_OFFICE_DOMAINS, 'Actions'))
    ->classes()
    ->toBeFinal()
    ->toExtend(Action::class);

arch('action input validates itself')
    ->expect(fn (): array => Arch::dataWithoutRules(Arch::domainClasses('RefactorCircus\BoxOffice', BOX_OFFICE_DOMAINS, 'Data')))
    ->toBeEmpty();

/*
 * Read actions change nothing, so they dispatch no events (the
 * actions-events standard): each is named here.
 */
const BOX_OFFICE_READ_ACTIONS = [
    'ListDisputesAction',
    'ListPayablesAction',
    'ListPaymentEventsAction',
    'ListPaymentsAction',
    'ListRefundsAction',
    'ShowPaymentAction',
    'ListMethodsAction',
    'ShowMethodSetupAction',
    'ListGatewayEventsAction',
];

arch('every action dispatches a starting and a finished event')
    ->expect(fn (): array => array_diff_key(Arch::actionEventGaps(BOX_OFFICE_DOMAINS.'/*/Actions/*.php'), array_flip(BOX_OFFICE_READ_ACTIONS)))
    ->toBeEmpty();

arch('read actions dispatch no events and write nothing')
    ->expect(fn (): array => array_values(array_filter(BOX_OFFICE_READ_ACTIONS, static function (string $action): bool {
        $files = glob(BOX_OFFICE_DOMAINS.'/*/Actions/'.$action.'.php') ?: [];
        $source = $files === [] ? '::dispatch(' : (string) file_get_contents($files[0]);

        return str_contains($source, '::dispatch(') || preg_match('/->(save|create|update|delete|insert\w*)\(/', $source) === 1;
    })))
    ->toBeEmpty();

arch('actions write inside a transaction')
    ->expect(fn (): array => Arch::writesOutsideTransactions(BOX_OFFICE_DOMAINS.'/*/Actions/*.php'))
    ->toBeEmpty();

arch('exceptions descend from BoxOfficeException')
    ->expect('RefactorCircus\BoxOffice\Exceptions')
    ->classes()
    ->toExtend(BoxOfficeException::class)
    ->ignoring(BoxOfficeException::class);

arch('Keen is reached only from the provider and Support\Audit')
    ->expect('RefactorCircus\BoxOffice')
    ->not->toUse('RefactorCircus\Keen')
    ->ignoring(['RefactorCircus\BoxOffice\BoxOfficeServiceProvider', 'RefactorCircus\BoxOffice\Support\Audit']);

arch('Guardian is reached only from Support\Approvals')
    ->expect('RefactorCircus\BoxOffice')
    ->not->toUse('RefactorCircus\Guardian')
    ->ignoring('RefactorCircus\BoxOffice\Support\Approvals');
