<?php

declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use RefactorCircus\BoxOffice\BoxOfficeServiceProvider;
use RefactorCircus\BoxOffice\Mcp\BoxOfficeServer;
use RefactorCircus\BoxOffice\Support\Analytics\PaymentProperties;
use RefactorCircus\BoxOffice\Support\Authorization\BoxOfficeAbilities;

/**
 * A file of the package, by its path from the root.
 */
function boxOfficeDoc(string $path): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/'.$path);
}

/**
 * The `box-office.*` route names the package registers (Keen's history
 * route and the webhook routes included).
 *
 * @return list<string>
 */
function boxOfficeRouteNames(): array
{
    $names = array_values(array_filter(
        array_map(fn (RoutingRoute $route): string => (string) $route->getName(), Route::getRoutes()->getRoutes()),
        fn (string $name): bool => str_starts_with($name, 'box-office.'),
    ));

    sort($names);

    return $names;
}

it('names every box-office route in the README (AC 71)', function (): void {
    $names = boxOfficeRouteNames();

    expect($names)->toContain('box-office.payments.store', 'box-office.history.index', 'box-office.webhooks.receive', 'box-office.webhooks.tokens');

    $missing = array_values(array_filter($names, fn (string $name): bool => ! str_contains(boxOfficeDoc('README.md'), '`'.$name.'`')));

    expect($missing)->toBe([]);
});

it('names every MCP tool in the README, Keen\'s history tool included', function (): void {
    $tools = array_map(fn (string $tool): string => app($tool)->name(), BoxOfficeServer::TOOLS);

    expect($tools)->toHaveCount(13);

    $missing = array_values(array_filter(
        [...$tools, 'list-box-office-history-tool'],
        fn (string $tool): bool => ! str_contains(boxOfficeDoc('README.md'), '`'.$tool.'`'),
    ));

    expect($missing)->toBe([]);
});

it('names every ability in the README\'s abilities table', function (): void {
    $missing = array_values(array_filter(
        array_keys(BoxOfficeAbilities::ABILITIES),
        fn (string $ability): bool => ! str_contains(boxOfficeDoc('README.md'), '| `'.$ability.'` |'),
    ));

    expect($missing)->toBe([]);
});

it('names every console command in the README', function (): void {
    $names = array_map(function (string $command): string {
        $instance = app($command);

        return $instance instanceof Command ? (string) $instance->getName() : '';
    }, BoxOfficeServiceProvider::COMMANDS);

    expect($names)->toHaveCount(9)->not->toContain('');

    $missing = array_values(array_filter($names, fn (string $name): bool => ! str_contains(boxOfficeDoc('README.md'), '`'.$name)));

    expect($missing)->toBe([]);
});

it('names every top-level config section in the README', function (): void {
    /** @var array<string, mixed> $config */
    $config = require dirname(__DIR__, 2).'/config/box-office.php';

    $missing = array_values(array_filter(
        array_keys($config),
        fn (string $section): bool => ! str_contains(boxOfficeDoc('README.md'), '`box-office.'.$section.'`'),
    ));

    expect($missing)->toBe([]);
});

it('has the sections the spec asks the README for', function (string $heading): void {
    expect(boxOfficeDoc('README.md'))->toContain("\n## {$heading}\n");
})->with([
    'Installation',
    'Configuration',
    'PCI DSS scope',
    'Money',
    'Idempotency',
    'Payment lifecycle',
    'Payables',
    'Payers',
    'Payment methods',
    'Captures, voids, refunds and disputes',
    'Webhooks',
    'Follow-ups',
    'Recovery runbook',
    'Console commands',
    'Schedule',
    'Encryption and key rotation',
    'HTTP API',
    'TypeScript client',
    'Atrium module',
    'MCP',
    'Approvals',
    'Permissions',
    'Audit history',
    'Cortex',
    'Spotlight',
    'Recipes',
    'Writing a driver',
    'What is not verified',
]);

it('says what keeps the host in SAQ A and when it becomes SAQ A-EP', function (): void {
    expect(boxOfficeDoc('README.md'))
        ->toContain('SAQ A-EP')
        ->toContain('hosted fields')
        ->toContain('6.4.3')
        ->toContain('11.6.1')
        ->toContain('server_side_encrypted_fields')
        ->toContain('raw_entry');
});

it('draws the payment lifecycle', function (): void {
    expect(boxOfficeDoc('README.md'))->toContain('stateDiagram-v2')->toContain('| `requires_capture` | `succeeded`, `canceled`, `failed` |');
});

it('gives the Spotlight block with the real event classes and the properties class (AC 67)', function (): void {
    $readme = boxOfficeDoc('README.md');

    foreach (['PaymentSucceededActionEvent', 'PaymentFailedActionEvent', 'RefundSucceededActionEvent', 'DisputeOpenedActionEvent', 'MethodSavedActionEvent', 'MethodDeletedActionEvent'] as $event) {
        $class = (array) glob(dirname(__DIR__, 2).'/src/Domains/*/Events/'.$event.'.php');

        expect($class)->toHaveCount(1)
            ->and($readme)->toContain($event.'::class =>');
    }

    expect($readme)->toContain('config/spotlight.php')->toContain(PaymentProperties::class);
});

it('shows a user and an organization payer (AC 68), and the Polycart and Impex recipes (AC 69)', function (): void {
    expect(boxOfficeDoc('README.md'))
        ->toContain("'user' => App\\Models\\User::class")
        ->toContain("'organization' =>")
        ->toContain('ConvertCartAction')
        ->toContain("Impex::send('payments-out'");
});

it('says the Adyen paths are verified only against faked HTTP', function (): void {
    expect(boxOfficeDoc('README.md'))
        ->toContain('faked HTTP')
        ->toContain('**Sessions**')
        ->toContain('**Disputes**')
        ->toContain('**Raw ACH**')
        ->toContain('MySQL');
});

it('ships the Atrium module and the TypeScript client in v0.1 on the roadmap, against tagged Guardian', function (): void {
    expect(boxOfficeDoc('docs/agent/product/roadmap.md'))
        ->toContain('## v0.1')
        ->toContain('Atrium module')
        ->toContain('TypeScript client')
        ->not->toContain('Guardian release pin')
        ->not->toContain('## v0.2')
        ->toContain('settled_at');
});

it('lists every migration in the CHANGELOG section to be released as v0.1.0', function (): void {
    $changelog = boxOfficeDoc('CHANGELOG.md');

    foreach ((array) glob(dirname(__DIR__, 2).'/database/migrations/*.php') as $migration) {
        expect($changelog)->toContain('`'.basename((string) $migration).'`');
    }

    expect($changelog)->toContain('To be released as v0.1.0');
});

it('replaces the Boost skill placeholder', function (): void {
    expect(boxOfficeDoc('resources/boost/skills/box-office-development/SKILL.md'))
        ->toContain('name: box-office-development')
        ->toContain('box-office.payments.store')
        ->not->toContain('replacing this placeholder');
});

it('keeps CLAUDE.md and AGENTS.md identical, with the ring-master block', function (): void {
    expect(boxOfficeDoc('CLAUDE.md'))->toBe(boxOfficeDoc('AGENTS.md'))
        ->and(boxOfficeDoc('AGENTS.md'))
        ->toContain('<!-- ring-master:start -->')
        ->toContain('composer openapi:generate')
        ->not->toContain('client:generate');
});
