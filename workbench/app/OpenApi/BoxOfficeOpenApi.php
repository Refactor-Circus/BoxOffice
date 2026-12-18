<?php

declare(strict_types=1);

namespace Workbench\App\OpenApi;

use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Routing\Route;
use RefactorCircus\BoxOffice\Domains\FollowUp\Resources\FollowUpResource;
use RefactorCircus\BoxOffice\Domains\Idempotency\Http\Middleware\RequireIdempotency;
use RefactorCircus\BoxOffice\Domains\Method\Resources\MethodResource;
use RefactorCircus\BoxOffice\Domains\Method\Resources\MethodSetupResource;
use RefactorCircus\BoxOffice\Domains\Payable\Resources\PayableResource;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\CaptureResource;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\DisputeResource;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentEventResource;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentLineResource;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentResource;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentSessionResource;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\RefundResource;
use RefactorCircus\BoxOffice\Domains\Recovery\Resources\RecoveryResource;
use RefactorCircus\BoxOffice\Domains\Webhook\Resources\GatewayEventResource;
use RefactorCircus\BoxOffice\Support\Approvals\ActionApprovals;
use RefactorCircus\BoxOffice\Support\Problems\Problem;
use RefactorCircus\Keen\Domains\Audit\Resources\AuditEntryResource;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * What Scramble cannot infer about BoxOffice's routes, written onto the
 * document it exports: the relative server and the Passport bearer scheme,
 * resource schemas from each resource's own `schema()` (amounts as the
 * `Money` component, `{value, currency}` in minor units), success bodies,
 * the `Idempotency-Key` header on every idempotent POST and DELETE, the RFC
 * 9457 problem documents (`application/problem+json`) each route can
 * answer, Guardian's approval problems and answer fields on the five gated
 * routes, the request fields that take a JSON object (which Scramble reads
 * from an `array` rule as a list of strings), and the webhook routes, whose
 * body and answers are the gateway's.
 *
 * Every value is fixed, so the export is the same on every machine and run.
 */
final class BoxOfficeOpenApi
{
    /**
     * The server every path is relative to: the default
     * `box-office.routes.prefix`, without a host.
     */
    public const string SERVER = '/box-office';

    /**
     * The API resources whose component schema is their own `schema()`.
     *
     * @var list<class-string<JsonResource>>
     */
    private const array RESOURCES = [
        PaymentResource::class,
        PaymentLineResource::class,
        PaymentSessionResource::class,
        PaymentEventResource::class,
        CaptureResource::class,
        RefundResource::class,
        DisputeResource::class,
        MethodResource::class,
        MethodSetupResource::class,
        PayableResource::class,
        GatewayEventResource::class,
        FollowUpResource::class,
        RecoveryResource::class,
        AuditEntryResource::class,
    ];

    /**
     * The request fields that take a JSON object, by request component and
     * dotted property path, with what they hold. Scramble reads their
     * `array` rule as a list of strings.
     *
     * @var array<string, array<string, string>>
     */
    private const array OBJECT_FIELDS = [
        'StorePaymentRequest' => [
            'payable' => 'The selection to pay for, validated by the payable type\'s own `rules()` (keyed inside `payable`), such as `{"invoices": ["INV-1"]}`. Never card data.',
            'payment_method.gateway_payload' => 'The gateway client SDK\'s payment method payload (hosted fields or drop-in), passed to the gateway as is. Never card data.',
        ],
        'StorePaymentSessionRequest' => [
            'payable' => 'The selection to pay for, validated by the payable type\'s own `rules()` (keyed inside `payable`), such as `{"invoices": ["INV-1"]}`. Never card data.',
        ],
        'StoreMethodRequest' => [
            'gateway_payload' => 'The gateway client SDK\'s payment method payload (hosted fields or drop-in), passed to the gateway as is. Never card data.',
        ],
        'ConfirmPaymentRequest' => [
            'payload' => 'The client SDK\'s result after the next action (3-D Secure or a redirect), passed to the gateway as is. Never card data.',
        ],
        'ConfirmMethodSetupRequest' => [
            'payload' => 'The client SDK\'s result after the next action (3-D Secure or a redirect), passed to the gateway as is. Never card data.',
        ],
    ];

    /**
     * Each route's success answers: status => one resource (`item`), a
     * numbered page of them (`page`), a cursor page (`cursor`, Keen's
     * history) or no body (`empty`).
     *
     * @var array<string, array<int, array{0: 'item'|'page'|'cursor'|'empty', 1: class-string<JsonResource>|null, 2?: string}>>
     */
    private const array SUCCESS = [
        'box-office.payables.index' => [200 => ['page', PayableResource::class]],
        'box-office.payments.index' => [200 => ['page', PaymentResource::class]],
        'box-office.payments.store' => [201 => ['item', PaymentResource::class, 'The payment, in any status but `failed` (`processing`, `requires_action`, `requires_capture`, `succeeded`, `unknown`).']],
        'box-office.payments.sessions.store' => [201 => ['item', PaymentSessionResource::class, 'The payment session for the gateway\'s drop-in or hosted page.']],
        'box-office.payments.show' => [200 => ['item', PaymentResource::class]],
        'box-office.payments.confirm' => [200 => ['item', PaymentResource::class, 'The payment after the 3-D Secure or redirect result.']],
        'box-office.payments.events.index' => [200 => ['page', PaymentEventResource::class]],
        'box-office.payments.captures.store' => [201 => ['item', CaptureResource::class, 'The capture, in whatever status it reached (`succeeded`, `pending` until the gateway confirms, `failed`, `unknown`).']],
        'box-office.payments.cancel' => [
            200 => ['item', PaymentResource::class, 'The payment, canceled.'],
            202 => ['item', PaymentResource::class, 'The payment, while the gateway has yet to confirm the void.'],
        ],
        'box-office.payments.refunds.index' => [200 => ['page', RefundResource::class]],
        'box-office.payments.refunds.store' => [201 => ['item', RefundResource::class, 'The refund, in whatever status it reached (`succeeded`, `pending` until the gateway confirms, `failed`, `unknown`).']],
        'box-office.disputes.index' => [200 => ['page', DisputeResource::class]],
        'box-office.methods.index' => [200 => ['page', MethodResource::class]],
        'box-office.methods.store' => [
            201 => ['item', MethodResource::class, 'The saved method.'],
            202 => ['item', MethodSetupResource::class, 'The setup, while it needs an action (`requires_action`) or waits for the gateway (`processing`).'],
        ],
        'box-office.methods.destroy' => [204 => ['empty', null, 'The method was removed (and its token disabled at the gateway).']],
        'box-office.method-setups.show' => [200 => ['item', MethodSetupResource::class]],
        'box-office.method-setups.confirm' => [200 => ['item', MethodSetupResource::class]],
        'box-office.gateway-events.index' => [200 => ['page', GatewayEventResource::class]],
        'box-office.gateway-events.replay' => [200 => ['item', GatewayEventResource::class, 'The event as processing left it.']],
        'box-office.follow-ups.index' => [200 => ['page', FollowUpResource::class]],
        'box-office.recoveries.index' => [200 => ['page', RecoveryResource::class]],
        'box-office.history.index' => [200 => ['cursor', AuditEntryResource::class, 'A cursor page of Keen\'s `AuditEntryResource`: BoxOffice\'s history, or one record\'s (`subject_type`, `subject_id`).']],
    ];

    /**
     * The routes Guardian's approval gate covers, by the approval key each
     * asks for.
     *
     * @var array<string, string>
     */
    public const array GATED = [
        'box-office.payments.store' => 'box-office.payment.create',
        'box-office.payments.captures.store' => 'box-office.payment.capture',
        'box-office.payments.cancel' => 'box-office.payment.cancel',
        'box-office.payments.refunds.store' => 'box-office.refund.create',
        'box-office.methods.destroy' => 'box-office.method.delete',
    ];

    /**
     * The routes that reach the gateway, and so may answer `503
     * gateway_unavailable`.
     */
    private const array GATEWAY_ROUTES = [
        'box-office.payments.store',
        'box-office.payments.sessions.store',
        'box-office.payments.confirm',
        'box-office.payments.captures.store',
        'box-office.payments.cancel',
        'box-office.payments.refunds.store',
        'box-office.methods.store',
        'box-office.methods.destroy',
        'box-office.method-setups.confirm',
    ];

    /**
     * The domain problems (beyond validation) each route may answer, by
     * status.
     *
     * @var array<string, array<int, list<string>>>
     */
    private const array PROBLEMS = [
        'box-office.payments.store' => [402 => ['payment_declined'], 422 => ['currency_mismatch']],
        'box-office.payments.sessions.store' => [422 => ['currency_mismatch']],
        'box-office.payments.confirm' => [402 => ['payment_declined']],
        'box-office.payments.captures.store' => [422 => ['currency_mismatch', 'operation_not_supported']],
        'box-office.payments.cancel' => [422 => ['operation_not_supported']],
        'box-office.payments.refunds.store' => [422 => ['currency_mismatch', 'operation_not_supported']],
        'box-office.methods.store' => [402 => ['method_declined']],
        'box-office.method-setups.confirm' => [402 => ['method_declined']],
    ];

    /**
     * @param  array<string, mixed>  $document  Scramble's export.
     * @param  array<string, Route>  $routes  The `box-office.*` routes, by name.
     * @return array<string, mixed>
     */
    public static function transform(array $document, array $routes): array
    {
        $document['servers'] = [['url' => self::SERVER, 'description' => 'The default `box-office.routes.prefix`; webhooks live under `box-office.webhooks.prefix` (`box-office/webhooks`).']];
        $document['security'] = [['passport' => []]];

        $components = self::arr($document['components'] ?? []);
        $components['schemas'] = [...self::objectFields(self::arr($components['schemas'] ?? [])), ...self::schemas()];
        $components['responses'] = [...self::arr($components['responses'] ?? []), ...self::responses()];
        $components['parameters'] = ['IdempotencyKey' => self::idempotencyKey()];
        $components['headers'] = self::headers();
        $components['securitySchemes'] = ['passport' => [
            'type' => 'http',
            'scheme' => 'bearer',
            'description' => 'A Passport access token: the API sits behind `box-office.routes.middleware` (`api`, `auth:api`).',
        ]];
        unset($components['schemas']['JsonResource']);
        ksort($components['schemas']);
        $document['components'] = $components;

        $paths = self::arr($document['paths'] ?? []);

        foreach ($paths as $path => $item) {
            $item = self::arr($item);

            foreach ($item as $method => $operation) {
                $operation = self::arr($operation);
                $name = is_string($operation['operationId'] ?? null) ? $operation['operationId'] : '';
                $route = $routes[$name] ?? null;

                if ($route === null) {
                    continue;
                }

                $item[$method] = str_starts_with($name, 'box-office.webhooks.')
                    ? self::webhook($operation, $name)
                    : self::operation($operation, $name, $route);
            }

            $paths[$path] = $item;
        }

        $document['paths'] = $paths;

        return $document;
    }

    /**
     * An API operation: idempotency, problems, approvals and success bodies.
     *
     * @param  array<array-key, mixed>  $operation
     * @return array<array-key, mixed>
     */
    private static function operation(array $operation, string $name, Route $route): array
    {
        $middleware = array_map(strval(...), $route->gatherMiddleware());
        $idempotent = in_array(RequireIdempotency::ALIAS, $middleware, true);
        $throttled = array_filter($middleware, static fn (string $entry): bool => str_starts_with($entry, 'throttle:')) !== [];
        $gated = isset(self::GATED[$name]);

        if ($idempotent) {
            $operation['parameters'] = [['$ref' => '#/components/parameters/IdempotencyKey'], ...self::arr($operation['parameters'] ?? [])];
        }

        if ($gated) {
            $operation = self::withApprovalAnswer($operation, $name);
        }

        /** @var array<int|string, mixed> $responses */
        $responses = [];

        foreach (self::SUCCESS[$name] ?? [] as $status => $success) {
            $responses[(string) $status] = self::success($success, $idempotent);
        }

        foreach (self::arr($operation['responses'] ?? []) as $status => $response) {
            $code = (int) $status;

            if ($code >= 200 && $code < 300 && isset(self::SUCCESS[$name])) {
                continue;
            }

            if (in_array($code, [401, 403, 404], true) || ($code >= 200 && $code < 300)) {
                $responses[(string) $status] = $response;
            }
        }

        $problems = self::PROBLEMS[$name] ?? [];

        if ($idempotent) {
            $responses['400'] = self::problem('The `Idempotency-Key` header is missing (while `box-office.idempotency.required`) or not 1-255 visible ASCII characters.', ['idempotency_key_missing', 'idempotency_key_invalid']);
            $responses['409'] = self::problem('A request with this `Idempotency-Key` is still running, or was abandoned (`abandoned: true`) until the key is pruned. Retry after `Retry-After`.', ['idempotency_in_progress'], ['Retry-After']);
            $problems[422] = [...($problems[422] ?? []), 'idempotency_key_reused'];
        }

        if (isset($problems[402])) {
            $responses['402'] = self::problem('Declined by the gateway. The record is under `'.(str_contains($name, 'method') ? 'setup' : 'payment').'`.', $problems[402]);
        }

        if ($gated) {
            $responses['403'] = [
                'description' => 'Forbidden: the caller lacks the ability or policy, or the operation needs an approval (`'.self::GATED[$name].'`). Approve, then call again with the same `Idempotency-Key` and body plus the answer fields.',
                'content' => [
                    'application/json' => ['schema' => self::message()],
                    'application/problem+json' => ['schema' => ['$ref' => '#/components/schemas/ApprovalProblem']],
                ],
            ];
            $responses['410'] = self::approvalProblem('The approval expired (`urn:guardian:problem:approval_expired`): start again without the answer fields.');
        }

        $responses['422'] = self::validation($problems[422] ?? [], $gated);

        if ($throttled || $gated) {
            $responses['429'] = self::problem(
                $gated ? 'Too many requests (`rate_limited`), or too many approval attempts (`urn:guardian:problem:approval_rate_limited`). Retry after `Retry-After`.' : 'Too many requests. Retry after `Retry-After`.',
                ['rate_limited'],
                ['Retry-After'],
                $gated,
            );
        }

        if (in_array($name, self::GATEWAY_ROUTES, true)) {
            $responses['503'] = self::problem(
                'Nothing reached the payment gateway'.($name === 'box-office.payments.store' || $name === 'box-office.methods.store' ? ' (the record is in the body)' : '').'; safe to retry with the same `Idempotency-Key`.'.($gated ? ' Or Guardian could not send the approval (`urn:guardian:problem:approval_unavailable`).' : ''),
                ['gateway_unavailable'],
                [],
                $gated,
            );
        }

        uksort($responses, static fn (int|string $left, int|string $right): int => (int) $left <=> (int) $right);
        $operation['responses'] = $responses;

        return $operation;
    }

    /**
     * A webhook route: unauthenticated, the gateway's own body and answers.
     *
     * @param  array<array-key, mixed>  $operation
     * @return array<array-key, mixed>
     */
    private static function webhook(array $operation, string $name): array
    {
        $tokens = $name === 'box-office.webhooks.tokens';

        $operation['summary'] = $tokens ? 'Receive token webhooks (gateways that send them separately, e.g. Adyen)' : 'Receive gateway webhooks';
        $operation['description'] = 'Called by the gateway, not by clients: outside the API middleware and unauthenticated, verified by the driver\'s signature (Adyen: HMAC in each item\'s `additionalData` or the `hmacsignature` header; Fake: `X-Fake-Signature`). Each verified notification is stored once (deduplicated per gateway) and processed on the queue; the acknowledgement is sent before any processing. Route `'.$name.'`, under `box-office.webhooks.prefix`, only while `box-office.webhooks.enabled`.';
        $operation['security'] = [];
        $operation['requestBody'] = [
            'required' => true,
            'description' => 'The notification body exactly as the gateway sends it.',
            'content' => ['application/json' => ['schema' => ['type' => ['object', 'array']]]],
        ];
        $operation['responses'] = [
            '200' => [
                'description' => 'Accepted: the driver\'s acknowledgement (Fake: `{"received": true}`; Adyen: `[accepted]`).',
                'content' => [
                    'application/json' => ['schema' => ['type' => 'object', 'properties' => ['received' => ['type' => 'boolean', 'const' => true]], 'required' => ['received']]],
                    'text/plain' => ['schema' => ['type' => 'string', 'const' => '[accepted]']],
                ],
            ],
            '400' => ['description' => 'Malformed: not JSON, no or too many items, or an unknown shape.'],
            '403' => ['description' => 'A bad signature, or a notification for another environment.'],
            '404' => ['description' => 'No such gateway is configured.'],
            '503' => ['description' => 'The gateway has no webhook secret configured.'],
        ];

        return $operation;
    }

    /**
     * Add Guardian's answer fields to a gated route's body.
     *
     * @param  array<array-key, mixed>  $operation
     * @return array<array-key, mixed>
     */
    private static function withApprovalAnswer(array $operation, string $name): array
    {
        $answer = ['$ref' => '#/components/schemas/ApprovalAnswer'];
        $body = self::arr($operation['requestBody'] ?? []);
        $schema = self::arr(self::arr(self::arr($body['content'] ?? [])['application/json'] ?? [])['schema'] ?? []);

        $operation['requestBody'] = [
            'required' => (bool) ($body['required'] ?? false),
            'description' => 'While Guardian approvals are on, answer an `approval_required` problem by sending the same request again with the approval fields (`'.self::GATED[$name].'`).',
            'content' => ['application/json' => ['schema' => $schema === [] ? $answer : ['allOf' => [$schema, $answer]]]],
        ];

        return $operation;
    }

    /**
     * @param  array{0: 'item'|'page'|'cursor'|'empty', 1: class-string<JsonResource>|null, 2?: string}  $success
     * @return array<string, mixed>
     */
    private static function success(array $success, bool $idempotent): array
    {
        $kind = $success[0];
        $resource = $success[1];
        $name = $resource === null ? '' : class_basename($resource);
        $ref = ['$ref' => '#/components/schemas/'.$name];
        $headers = $idempotent ? ['headers' => ['Idempotent-Replayed' => ['$ref' => '#/components/headers/Idempotent-Replayed']]] : [];

        if ($kind === 'empty') {
            return ['description' => $success[2] ?? 'No content.', ...$headers];
        }

        $nullableString = ['type' => ['string', 'null']];

        $body = match ($kind) {
            'item' => self::object(['data' => $ref]),
            'cursor' => self::object([
                'data' => ['type' => 'array', 'items' => $ref],
                'links' => self::object(['first' => $nullableString, 'last' => $nullableString, 'prev' => $nullableString, 'next' => $nullableString]),
                'meta' => self::object([
                    'path' => ['type' => 'string'],
                    'per_page' => ['type' => 'integer'],
                    'next_cursor' => $nullableString + ['description' => 'Pass as `cursor` for the next page; null on the last.'],
                    'prev_cursor' => $nullableString,
                ]),
            ]),
            'page' => self::object([
                'data' => ['type' => 'array', 'items' => $ref],
                'links' => self::object(['first' => $nullableString, 'last' => $nullableString, 'prev' => $nullableString, 'next' => $nullableString]),
                'meta' => self::object([
                    'current_page' => ['type' => 'integer'],
                    'from' => ['type' => ['integer', 'null']],
                    'last_page' => ['type' => 'integer'],
                    'path' => ['type' => 'string'],
                    'per_page' => ['type' => 'integer'],
                    'to' => ['type' => ['integer', 'null']],
                    'total' => ['type' => 'integer'],
                ]),
            ]),
        };

        return [
            'description' => $success[2] ?? ($kind === 'item' ? "`{$name}`" : "A page of `{$name}`"),
            ...$headers,
            'content' => ['application/json' => ['schema' => $body]],
        ];
    }

    /**
     * A problem response.
     *
     * @param  list<string>  $types
     * @param  list<string>  $headers
     * @return array<string, mixed>
     */
    private static function problem(string $description, array $types, array $headers = [], bool $approval = false): array
    {
        $response = ['description' => $description.' Problem types: '.self::types($types).'.'];

        if ($headers !== []) {
            $response['headers'] = array_combine($headers, array_map(static fn (string $header): array => ['$ref' => '#/components/headers/'.$header], $headers));
        }

        $response['content'] = ['application/problem+json' => ['schema' => $approval
            ? ['oneOf' => [['$ref' => '#/components/schemas/Problem'], ['$ref' => '#/components/schemas/ApprovalProblem']]]
            : ['$ref' => '#/components/schemas/Problem']]];

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private static function approvalProblem(string $description): array
    {
        return ['description' => $description, 'content' => ['application/problem+json' => ['schema' => ['$ref' => '#/components/schemas/ApprovalProblem']]]];
    }

    /**
     * The 422 answer: validation, plus the route's domain problems.
     *
     * @param  list<string>  $types
     * @return array<string, mixed>
     */
    private static function validation(array $types, bool $gated): array
    {
        $description = 'The request is not valid (`validation_error`, with `errors` by field)'
            .($types === [] ? '' : ', or '.self::types($types))
            .($gated ? ', or the approval answer is wrong (`urn:guardian:problem:approval_invalid`)' : '')
            .'.';

        return self::problem(rtrim($description, '.'), ['validation_error', ...$types], [], $gated);
    }

    /**
     * @param  list<string>  $types
     */
    private static function types(array $types): string
    {
        return implode(', ', array_map(static fn (string $type): string => '`'.Problem::TYPE_PREFIX.$type.'`', array_values(array_unique($types))));
    }

    /**
     * The component schemas: resources, `Money`, problems and the approval
     * answer.
     *
     * @return array<string, mixed>
     */
    private static function schemas(): array
    {
        $factory = new JsonSchemaTypeFactory;
        $schemas = [];

        foreach (self::RESOURCES as $resource) {
            $schemas[class_basename($resource)] = self::money($factory->object($resource::schema($factory))->toArray());
        }

        /** @var array<string, string> $titles */
        $titles = require dirname(__DIR__, 3).'/lang/en/problems.php';
        $types = array_map(static fn (string $type): string => Problem::TYPE_PREFIX.$type, array_keys($titles));

        $schemas['Money'] = [
            'type' => 'object',
            'description' => 'An amount in the currency\'s ISO 4217 minor units (cents for USD, yen for JPY, fils for KWD): never a decimal or float.',
            'properties' => [
                'value' => ['type' => 'integer', 'description' => 'Minor units.'],
                'currency' => ['type' => 'string', 'description' => 'ISO 4217 code.', 'minLength' => 3, 'maxLength' => 3],
            ],
            'required' => ['value', 'currency'],
        ];

        $schemas['Problem'] = [
            'type' => 'object',
            'description' => 'An RFC 9457 problem document (`application/problem+json`). Extensions sit beside the standard members: `errors` (validation), `payment` or `setup` (declines and gateway failures), `gateway`, `operation`, `abandoned`.',
            'properties' => [
                'type' => ['type' => 'string', 'description' => 'A URN naming the problem: `'.Problem::TYPE_PREFIX.'{type}`, or Guardian\'s `urn:guardian:problem:{code}`.', 'examples' => $types],
                'title' => ['type' => 'string'],
                'status' => ['type' => 'integer'],
                'detail' => ['type' => 'string'],
                'instance' => ['type' => 'string'],
                'errors' => ['type' => 'object', 'description' => 'Validation messages by field (`validation_error`).', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
            ],
            'required' => ['type', 'title', 'status'],
            'additionalProperties' => true,
        ];

        $schemas['ApprovalProblem'] = [
            'type' => 'object',
            'description' => 'Guardian\'s approval gate: `urn:guardian:problem:{approval_required|approval_invalid|approval_expired|approval_rate_limited|approval_unavailable}`.',
            'properties' => [
                'type' => ['type' => 'string', 'examples' => array_map(static fn (string $code): string => 'urn:guardian:problem:'.$code, ['approval_required', 'approval_invalid', 'approval_expired', 'approval_rate_limited', 'approval_unavailable'])],
                'title' => ['type' => 'string'],
                'status' => ['type' => 'integer'],
                'detail' => ['type' => 'string'],
                'code' => ['type' => 'string'],
                'approval' => [
                    'type' => 'object',
                    'description' => 'The approval to answer. Never the code or the full destination.',
                    'properties' => [
                        'id' => ['type' => 'string', 'description' => 'The approval\'s id: send it back as `approval_id`.'],
                        'action' => ['type' => 'string', 'description' => 'The approval key, such as `box-office.payment.capture`.'],
                        'status' => ['type' => 'string', 'description' => 'Guardian\'s approval status, such as `pending`.'],
                        'method' => ['type' => 'string', 'description' => 'The method the code went by (email, sms, totp, passkey).'],
                        'methods' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'The methods the holder may approve with.'],
                        'destination' => ['type' => 'string', 'description' => 'Where the code went, masked.'],
                        'expires_at' => ['type' => 'string', 'format' => 'date-time'],
                        'title' => ['type' => 'string', 'description' => 'What is being approved, for the holder.'],
                        'summary' => ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => 'The facts the holder approves, by label (amount and currency, payable, payer, method brand and last four).'],
                        'passkey_options' => ['type' => 'object', 'description' => 'WebAuthn request options, when the method is a passkey.'],
                    ],
                    'required' => ['id', 'action', 'status', 'methods', 'expires_at', 'title', 'summary'],
                ],
                'retry_after' => ['type' => 'integer'],
            ],
            'required' => ['type', 'title', 'status', 'code'],
            'additionalProperties' => true,
        ];

        $schemas['ApprovalAnswer'] = [
            'type' => 'object',
            'description' => 'Guardian\'s answer fields. They are left out of the idempotency fingerprint, so the answered call reuses the same `Idempotency-Key`.',
            'properties' => array_combine(ActionApprovals::ANSWER_FIELDS, [
                ['type' => 'string', 'description' => 'The approval\'s id, from the `approval_required` problem.'],
                ['type' => 'string', 'description' => 'The one-time code the holder received.'],
                ['type' => 'object', 'description' => 'A passkey assertion, for the passkey method.'],
                ['type' => 'string', 'description' => 'The method to approve with (passkey, totp, email, sms).'],
                ['type' => 'boolean', 'description' => 'Send the code again.'],
            ]),
        ];

        return $schemas;
    }

    /**
     * Type each request field in `OBJECT_FIELDS` as a JSON object.
     *
     * @param  array<array-key, mixed>  $schemas
     * @return array<array-key, mixed>
     */
    private static function objectFields(array $schemas): array
    {
        foreach (self::OBJECT_FIELDS as $component => $fields) {
            if (! isset($schemas[$component])) {
                continue;
            }

            $schema = self::arr($schemas[$component]);

            foreach ($fields as $path => $description) {
                $schema = self::withObjectField($schema, explode('.', $path), $description);
            }

            $schemas[$component] = $schema;
        }

        return $schemas;
    }

    /**
     * @param  array<array-key, mixed>  $schema
     * @param  list<string>  $path
     * @return array<array-key, mixed>
     */
    private static function withObjectField(array $schema, array $path, string $description): array
    {
        $field = array_shift($path);
        $properties = self::arr($schema['properties'] ?? []);

        if ($field === null || ! isset($properties[$field])) {
            return $schema;
        }

        $current = self::arr($properties[$field]);
        // A required `array` rule (Scramble's `minItems: 1`) refuses an empty object.
        $nonEmpty = isset($current['minItems']) ? ['minProperties' => $current['minItems']] : [];

        $properties[$field] = $path === []
            ? ['type' => 'object', 'description' => $description, 'additionalProperties' => true, ...$nonEmpty]
            : self::withObjectField($current, $path, $description);
        $schema['properties'] = $properties;

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private static function responses(): array
    {
        return ['ValidationException' => self::problem('The request is not valid (`validation_error`, with `errors` by field)', ['validation_error'])];
    }

    /**
     * @return array<string, mixed>
     */
    private static function idempotencyKey(): array
    {
        return [
            'name' => 'Idempotency-Key',
            'in' => 'header',
            'required' => true,
            'description' => 'A key unique to this operation (a UUID). Sending the same key and body again replays the first answer (`Idempotent-Replayed: true`); the same key with another body answers `422 idempotency_key_reused`. Required while `box-office.idempotency.required` (the default). Kept for `box-office.idempotency.retention_hours`.',
            'schema' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'pattern' => '^[\x21-\x7E]+$'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function headers(): array
    {
        return [
            'Idempotent-Replayed' => ['description' => '`true` when this answer is a replay of the first one for the key.', 'schema' => ['type' => 'string', 'const' => 'true']],
            'Retry-After' => ['description' => 'Seconds to wait before retrying.', 'schema' => ['type' => 'integer']],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function message(): array
    {
        return self::object(['message' => ['type' => 'string']]);
    }

    /**
     * Point every `{value, currency}` object at the `Money` component.
     *
     * @param  array<array-key, mixed>  $schema
     * @return array<array-key, mixed>
     */
    private static function money(array $schema): array
    {
        $properties = self::arr($schema['properties'] ?? []);

        if (($schema['type'] ?? null) === 'object' && array_keys($properties) === ['value', 'currency']) {
            return ['$ref' => '#/components/schemas/Money'];
        }

        if (($schema['type'] ?? null) === ['object', 'null'] && array_keys($properties) === ['value', 'currency']) {
            return ['anyOf' => [['$ref' => '#/components/schemas/Money'], ['type' => 'null']]];
        }

        foreach ($schema as $key => $value) {
            if (is_array($value)) {
                $schema[$key] = self::money($value);
            }
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private static function object(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties)];
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function arr(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
