<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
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
            fn (string $path): bool => str_ends_with($path, '.php') && ! str_ends_with(str_replace('\\', '/', $path), 'Support/Tables.php'),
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

arch('every event is a lifecycle event or an action\'s starting, finished or failed event')
    ->expect(fn (): array => array_values(array_filter(
        Arch::domainClasses('RefactorCircus\BoxOffice', BOX_OFFICE_DOMAINS, 'Events'),
        fn (string $event): bool => ! is_subclass_of($event, ModelLifecycleEvent::class)
            && ! is_subclass_of($event, ActionStartingEvent::class)
            && ! is_subclass_of($event, ActionFinishedEvent::class)
            && ! is_subclass_of($event, ActionFailedEvent::class),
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
    'ListFollowUpsAction',
    'ListRecoveriesAction',
];

arch('every action dispatches a starting, a finished and a failed event')
    ->expect(fn (): array => array_diff_key(Arch::actionEventGaps(BOX_OFFICE_DOMAINS.'/*/Actions/*.php', failed: true), array_flip(BOX_OFFICE_READ_ACTIONS)))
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

// AC 3 also allows the MCP write tools; they reach Guardian through
// Support\Approvals\ActionApprovals, so the rule stays the stricter one.
arch('Guardian is reached only from Support\Approvals')
    ->expect('RefactorCircus\BoxOffice')
    ->not->toUse('RefactorCircus\Guardian')
    ->ignoring('RefactorCircus\BoxOffice\Support\Approvals');

/*
 * Every PHP file under src/, by path.
 *
 * @return list<string>
 */
function boxOfficeSourceFiles(): array
{
    $files = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__).'/src', FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file instanceof SplFileInfo && str_ends_with($file->getPathname(), '.php')) {
            $files[] = str_replace('\\', '/', $file->getPathname());
        }
    }

    sort($files);

    return $files;
}

/*
 * The `file:line` of every line of the given files matching the pattern.
 *
 * @param  list<string>  $files
 * @return list<string>
 */
function boxOfficeMatchingLines(array $files, string $pattern): array
{
    $found = [];

    foreach ($files as $file) {
        foreach (file($file) ?: [] as $number => $line) {
            if (preg_match($pattern, $line, $match) === 1) {
                $found[] = str_replace(dirname(__DIR__).'/', '', $file).':'.($number + 1).' '.$match[0];
            }
        }
    }

    return $found;
}

// Hosts compose these packages with BoxOffice (README recipes); BoxOffice
// itself never names them (AC 3): not in a `use`, a type or a string. A text
// scan rather than toUse(): resolving six whole packages for toUse() runs
// the arch suite out of memory.
arch('the package names no Polycart, Roster, Impex, Spotlight, Atrium or Cortex class')
    ->expect(fn (): array => boxOfficeMatchingLines(boxOfficeSourceFiles(), '/RefactorCircus\\\\{1,2}(Polycart|Roster|Impex|Spotlight|Atrium|Cortex)\b/'))
    ->toBeEmpty();

arch('the package uses no Pennant')
    ->expect('RefactorCircus\BoxOffice')
    ->not->toUse('Laravel\Pennant');

arch('the package names no Pennant class, even as a string')
    ->expect(fn (): array => boxOfficeMatchingLines(boxOfficeSourceFiles(), '/Laravel\\\\{1,2}Pennant\b/'))
    ->toBeEmpty();

/*
 * The `file:line` of every class_exists() call on a suite class: a string
 * naming RefactorCircus, or a `::class` imported from a RefactorCircus
 * package other than BoxOffice.
 *
 * @param  list<string>  $files
 * @return list<string>
 */
function boxOfficeSuiteClassExistsGuards(array $files): array
{
    $found = [];

    foreach ($files as $file) {
        $source = (string) file_get_contents($file);
        preg_match_all('/^use\s+([\w\\\\]+)(?:\s+as\s+(\w+))?;/m', $source, $imports, PREG_SET_ORDER);
        $aliases = [];

        foreach ($imports as $import) {
            $aliases[$import[2] ?? '' ?: class_basename($import[1])] = $import[1];
        }

        foreach (file($file) ?: [] as $number => $line) {
            if (preg_match('/class_exists\(\s*(?:[\'"]\\\\?([\w\\\\]+)[\'"]|\\\\?([\w\\\\]+)::class)/', $line, $match) !== 1) {
                continue;
            }

            $class = ($match[1] ?? '') !== '' ? $match[1] : ($aliases[$match[2] ?? ''] ?? ($match[2] ?? ''));
            $class = str_replace('\\\\', '\\', ltrim($class, '\\'));

            if (str_starts_with($class, 'RefactorCircus\\') && ! str_starts_with($class, 'RefactorCircus\\BoxOffice\\')) {
                $found[] = str_replace(dirname(__DIR__).'/', '', $file).':'.($number + 1).' '.$class;
            }
        }
    }

    return $found;
}

// Suite packages are required, never probed for (AC 3).
arch('no class_exists() guard on a suite class')
    ->expect(fn (): array => boxOfficeSuiteClassExistsGuards(boxOfficeSourceFiles()))
    ->toBeEmpty();

/*
 * Gateway field names (AC 4): they belong to the drivers alone, so every
 * other domain speaks the neutral vocabulary (`account`, `reference`,
 * `customerReference`, `token`, ...).
 */
const BOX_OFFICE_GATEWAY_VOCABULARY = [
    'merchantAccount',
    'pspReference',
    'storedPaymentMethodId',
    'shopperInteraction',
    'hmacSignature',
    'recurringProcessingModel',
    'shopperReference',
    'additionalData',
    'eventCode',
];

arch('gateway field names appear only in the Adyen and Fake drivers')
    ->expect(fn (): array => boxOfficeMatchingLines(
        array_values(array_filter(
            boxOfficeSourceFiles(),
            fn (string $file): bool => preg_match('#/src/Domains/Gateway/Drivers/(Adyen|Fake)/#', $file) !== 1,
        )),
        '/\b('.implode('|', BOX_OFFICE_GATEWAY_VOCABULARY).')\b/i',
    ))
    ->toBeEmpty();
