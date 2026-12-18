<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Support\Problems\Problem;
use Symfony\Component\Process\Process;

const BOX_OFFICE_OPENAPI_REGENERATE = 'openapi.json is out of date: run `composer openapi:generate` and commit the result.';

/**
 * The routes Guardian's approval gate covers (AC 62).
 */
const BOX_OFFICE_GATED_ROUTES = [
    'box-office.payments.store',
    'box-office.payments.captures.store',
    'box-office.payments.cancel',
    'box-office.payments.refunds.store',
    'box-office.methods.destroy',
];

/**
 * The package root, where openapi.json lives.
 */
function boxOfficeRoot(string $path = ''): string
{
    return dirname(__DIR__, 2).($path === '' ? '' : '/'.$path);
}

/**
 * Run a Testbench command against the workbench, as `composer
 * openapi:generate` does, and return its output.
 *
 * Testbench copies workbench/.env.example over the shared skeleton's `.env`
 * while a command runs, and test processes booting meanwhile would load it
 * (its database queue, for one). A parallel-testing token of its own makes
 * the child write and read `.env_test_openapi` instead.
 *
 * @param  array<int, string>  $arguments
 */
function boxOfficeTestbench(array $arguments): string
{
    $process = new Process(
        [PHP_BINARY, 'vendor/bin/testbench', ...$arguments],
        boxOfficeRoot(),
        ['LARAVEL_PARALLEL_TESTING' => '1', 'TEST_TOKEN' => 'openapi'],
        timeout: 180,
    );
    $process->run();

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput().$process->getOutput());

    return $process->getOutput();
}

/**
 * @return array<string, mixed>
 */
function boxOfficeDecode(string $json): array
{
    /** @var array<string, mixed> $decoded */
    $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

    return $decoded;
}

/**
 * A fresh `workbench:openapi` export, decoded. Exported once per process:
 * the export boots the workbench in a child process.
 *
 * @return array<string, mixed>
 */
function boxOfficeExportedOpenApi(): array
{
    static $document = null;

    if ($document === null) {
        $path = (string) tempnam(sys_get_temp_dir(), 'box-office-openapi-');

        try {
            boxOfficeTestbench(['workbench:openapi', $path]);
            $document = boxOfficeDecode((string) file_get_contents($path));
        } finally {
            @unlink($path);
        }
    }

    return $document;
}

/**
 * The `box-office.*` routes the workbench registers, by name, with their
 * methods.
 *
 * @return array<string, string>
 */
function boxOfficeWorkbenchRoutes(): array
{
    static $routes = null;

    if ($routes === null) {
        /** @var array<int, array{name?: string|null, method?: string}> $listed */
        $listed = json_decode(boxOfficeTestbench(['route:list', '--json', '--name=box-office.']), true, flags: JSON_THROW_ON_ERROR);

        $routes = [];

        foreach ($listed as $route) {
            $name = (string) ($route['name'] ?? '');

            if (str_starts_with($name, 'box-office.')) {
                $routes[$name] = (string) ($route['method'] ?? '');
            }
        }

        ksort($routes);
    }

    return $routes;
}

/**
 * The committed openapi.json, decoded.
 *
 * @return array<string, mixed>
 */
function boxOfficeOpenApi(): array
{
    return boxOfficeDecode((string) file_get_contents(boxOfficeRoot('openapi.json')));
}

/**
 * Every operation of the committed document, by operationId (the route
 * name), with its HTTP method under `method`.
 *
 * @return array<string, array<string, mixed>>
 */
function boxOfficeOperations(): array
{
    $operations = [];

    foreach ((array) boxOfficeOpenApi()['paths'] as $item) {
        foreach ((array) $item as $method => $operation) {
            if (in_array($method, ['get', 'put', 'post', 'patch', 'delete'], true) && is_array($operation)) {
                $operations[(string) ($operation['operationId'] ?? strtoupper((string) $method).' (no operationId)')] = [...$operation, 'method' => $method];
            }
        }
    }

    ksort($operations);

    return $operations;
}

/**
 * @return array<string, mixed>
 */
function boxOfficeOperation(string $routeName): array
{
    return boxOfficeOperations()[$routeName] ?? [];
}

it('matches a fresh workbench:openapi export', function (): void {
    expect(boxOfficeExportedOpenApi())->toBe(boxOfficeOpenApi(), BOX_OFFICE_OPENAPI_REGENERATE);
});

it('is an OpenAPI 3.1 document for BoxOffice 0.1.0 under a fixed /box-office server', function (): void {
    $document = boxOfficeOpenApi();

    expect((string) $document['openapi'])->toStartWith('3.1')
        ->and($document['info']['title'] ?? null)->toBe('BoxOffice')
        ->and($document['info']['version'] ?? null)->toBe('0.1.0')
        ->and(array_column((array) $document['servers'], 'url'))->toBe(['/box-office']);
});

it('has one operation, named for its route, for every box-office route the workbench registers', function (): void {
    $routes = array_keys(boxOfficeWorkbenchRoutes());

    expect($routes)->toContain('box-office.payments.store', 'box-office.webhooks.receive', 'box-office.webhooks.tokens', 'box-office.history.index')
        ->and(array_keys(boxOfficeOperations()))->toBe($routes, BOX_OFFICE_OPENAPI_REGENERATE);
});

it('takes an Idempotency-Key header on every API POST and DELETE, and on no webhook', function (): void {
    $missing = [];

    foreach (boxOfficeOperations() as $name => $operation) {
        $refs = array_column((array) ($operation['parameters'] ?? []), '$ref');
        $takesKey = in_array('#/components/parameters/IdempotencyKey', $refs, true);
        $webhook = str_starts_with($name, 'box-office.webhooks.');
        $mutating = in_array($operation['method'], ['post', 'delete'], true);

        if ($takesKey !== ($mutating && ! $webhook)) {
            $missing[] = $name;
        }
    }

    expect($missing)->toBe([])
        ->and(boxOfficeOpenApi()['components']['parameters']['IdempotencyKey'] ?? [])
        ->toMatchArray(['name' => 'Idempotency-Key', 'in' => 'header', 'required' => true]);
});

it('names every problem type as an application/problem+json document', function (): void {
    $json = (string) file_get_contents(boxOfficeRoot('openapi.json'));
    /** @var array<string, string> $titles */
    $titles = require boxOfficeRoot('lang/en/problems.php');

    foreach (array_keys($titles) as $type) {
        expect($json)->toContain(Problem::TYPE_PREFIX.$type);
    }

    $payment = boxOfficeOperation('box-office.payments.store')['responses'];

    expect(array_keys($payment['402']['content'] ?? []))->toBe(['application/problem+json'])
        ->and(array_keys($payment['422']['content'] ?? []))->toBe(['application/problem+json'])
        ->and(boxOfficeOpenApi()['components']['schemas']['Problem']['required'] ?? [])->toBe(['type', 'title', 'status']);
});

it('answers Guardian\'s approval problems on the five gated routes, and takes the answer fields', function (string $name): void {
    $operation = boxOfficeOperation($name);
    $responses = (array) $operation['responses'];

    expect($responses['403']['content']['application/problem+json']['schema'] ?? null)->toBe(['$ref' => '#/components/schemas/ApprovalProblem'])
        ->and($responses)->toHaveKeys(['410', '422', '429'])
        ->and(json_encode($operation['requestBody'] ?? [], JSON_UNESCAPED_SLASHES))->toContain('#/components/schemas/ApprovalAnswer');
})->with(BOX_OFFICE_GATED_ROUTES);

it('asks no approval on the routes Guardian does not gate', function (): void {
    $gated = array_keys(array_filter(
        boxOfficeOperations(),
        fn (array $operation): bool => str_contains((string) json_encode($operation), 'ApprovalProblem'),
    ));

    sort($gated);
    $expected = BOX_OFFICE_GATED_ROUTES;
    sort($expected);

    expect($gated)->toBe($expected);
});

it('describes amounts as {value, currency} in integer minor units', function (): void {
    $schemas = (array) boxOfficeOpenApi()['components']['schemas'];

    expect($schemas['Money']['properties']['value']['type'] ?? null)->toBe('integer')
        ->and($schemas['Money']['required'] ?? null)->toBe(['value', 'currency'])
        ->and($schemas['PaymentResource']['properties']['amount'] ?? null)->toBe(['$ref' => '#/components/schemas/Money'])
        ->and($schemas['RefundResource']['properties']['amount'] ?? null)->toBe(['$ref' => '#/components/schemas/Money'])
        ->and($schemas['CapturePaymentRequest']['properties']['amount']['properties']['value']['type'] ?? null)->toBe('integer');
});

it('leaves the webhook routes unauthenticated, with the gateway\'s own answers', function (string $name): void {
    $operation = boxOfficeOperation($name);

    expect($operation['security'] ?? null)->toBe([])
        ->and(array_keys((array) $operation['responses']))->toBe([200, 400, 403, 404, 503]);
})->with(['box-office.webhooks.receive', 'box-office.webhooks.tokens']);

it('holds no machine-specific value', function (): void {
    $json = (string) file_get_contents(boxOfficeRoot('openapi.json'));

    expect($json)->not->toContain(boxOfficeRoot(), 'base64:')
        ->and($json)->not->toMatch('#https?://#');
});

it('lists follow-ups and recoveries as pages of their resources', function (string $name, string $resource): void {
    $schema = boxOfficeOperation($name)['responses']['200']['content']['application/json']['schema'] ?? [];
    $components = (array) boxOfficeOpenApi()['components']['schemas'];

    expect($schema['properties']['data']['items'] ?? null)->toBe(['$ref' => '#/components/schemas/'.$resource])
        ->and($schema['properties']['meta']['properties'] ?? [])->toHaveKey('total')
        ->and($components)->toHaveKey($resource);
})->with([
    ['box-office.follow-ups.index', 'FollowUpResource'],
    ['box-office.recoveries.index', 'RecoveryResource'],
]);

it('describes FollowUpResource and RecoveryResource from their schema()', function (): void {
    $schemas = (array) boxOfficeOpenApi()['components']['schemas'];

    expect($schemas['FollowUpResource']['required'] ?? [])->toBe([
        'payment', 'name', 'state', 'attempts', 'attempted_at', 'lease_expires_at', 'error_code', 'receipt', 'received_at',
        'reconciliation', 'remote_delivery_state', 'remote_processor_state', 'checked_at', 'status_next_at', 'created_at', 'updated_at',
    ])
        ->and($schemas['FollowUpResource']['properties']['state']['enum'] ?? [])->toBe(['pending', 'sending', 'delivered', 'unknown', 'failed'])
        ->and($schemas['RecoveryResource']['required'] ?? [])->toBe([
            'payment', 'subject_type', 'subject_id', 'operation', 'actor', 'evidence', 'outcome', 'previous_state', 'gateway_view', 'keys', 'created_at',
        ])
        ->and($schemas['RecoveryResource']['properties']['outcome']['enum'] ?? [])->toBe(['previewed', 'refused', 'applied', 'not_applied']);
});

it('types the request fields that take a JSON object as objects', function (string $component, string $path): void {
    $schema = (array) boxOfficeOpenApi()['components']['schemas'][$component];

    foreach (explode('.', $path) as $field) {
        $schema = (array) ($schema['properties'][$field] ?? []);
    }

    expect($schema['type'] ?? null)->toBe('object')
        ->and($schema)->not->toHaveKey('items')
        ->and($schema['description'] ?? '')->not->toBe('');
})->with([
    ['StorePaymentRequest', 'payment_method.gateway_payload'],
    ['StorePaymentRequest', 'payable'],
    ['StorePaymentSessionRequest', 'payable'],
    ['StoreMethodRequest', 'gateway_payload'],
    ['ConfirmPaymentRequest', 'payload'],
    ['ConfirmMethodSetupRequest', 'payload'],
]);

it('lists the properties of the approval in an approval problem', function (): void {
    $approval = boxOfficeOpenApi()['components']['schemas']['ApprovalProblem']['properties']['approval'] ?? [];

    expect($approval['type'] ?? null)->toBe('object')
        ->and(array_keys($approval['properties'] ?? []))->toBe(['id', 'action', 'status', 'method', 'methods', 'destination', 'expires_at', 'title', 'summary', 'passkey_options'])
        ->and($approval['required'] ?? [])->toBe(['id', 'action', 'status', 'methods', 'expires_at', 'title', 'summary']);
});
