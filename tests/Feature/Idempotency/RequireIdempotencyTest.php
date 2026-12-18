<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use RefactorCircus\BoxOffice\Domains\Idempotency\Http\Middleware\RequireIdempotency;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\ActorKey;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\Fingerprint;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\RequestKey;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\BoxOffice\Tests\Feature\Idempotency\Fixtures\IdempotencyProbeRequest;
use Symfony\Component\HttpFoundation\Response;
use Workbench\App\Models\User;

const IDEMPOTENCY_PROBE = 'box-office.test.idempotency.probe';

beforeEach(function (): void {
    IdempotencyProbeRequest::$executions = 0;

    Route::middleware(['auth:api', RequireIdempotency::ALIAS])->group(function (): void {
        Route::post('box-office-test/probe', fn (IdempotencyProbeRequest $request): Response => $request->persist())
            ->name(IDEMPOTENCY_PROBE);
        Route::post('box-office-test/other', fn (IdempotencyProbeRequest $request): Response => $request->persist())
            ->name('box-office.test.idempotency.other');
        Route::delete('box-office-test/probe/{thing}', fn (IdempotencyProbeRequest $request): Response => $request->persist())
            ->name('box-office.test.idempotency.delete');
        Route::get('box-office-test/probe', fn (): array => ['ok' => true])
            ->name('box-office.test.idempotency.show');
    });

    Route::getRoutes()->refreshNameLookups();
});

/**
 * Sign a user in (session and `api` guard, see TestCase::be()) and send the probe with an Idempotency-Key.
 *
 * @param  array<string, mixed>  $body
 * @return TestResponse<Response>
 */
function idempotentProbe(User $user, ?string $key, array $body = ['amount' => 100], string $route = IDEMPOTENCY_PROBE): TestResponse
{
    test()->actingAs($user);

    return test()->postJson(route($route), $body, $key === null ? [] : ['Idempotency-Key' => $key]);
}

/**
 * A row for the probe route, as a request still holding its lock.
 */
function lockedProbeKey(User $user, string $key, DateTimeInterface $lockedAt): IdempotencyKeyModel
{
    return IdempotencyKeyModel::factory()->create([
        'scope' => RequestKey::scope(ActorKey::of($user), IDEMPOTENCY_PROBE),
        'key' => $key,
        'fingerprint' => Fingerprint::of('POST', IDEMPOTENCY_PROBE, [], ['amount' => 100]),
        'locked_at' => $lockedAt,
    ]);
}

it('answers 400 idempotency_key_missing without the header', function (): void {
    idempotentProbe(user(), null)
        ->assertStatus(400)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('type', 'urn:box-office:problem:idempotency_key_missing');

    expect(IdempotencyProbeRequest::$executions)->toBe(0);
});

it('answers 400 idempotency_key_invalid for a key that is not 1 to 255 visible ASCII characters', function (string $key): void {
    idempotentProbe(user(), $key)
        ->assertStatus(400)
        ->assertJsonPath('type', 'urn:box-office:problem:idempotency_key_invalid');

    expect(IdempotencyProbeRequest::$executions)->toBe(0)
        ->and(IdempotencyKeyModel::query()->count())->toBe(0);
})->with([
    'too long' => [str_repeat('k', 256)],
    'space' => ['has space'],
    'non-ASCII' => ['clé'],
]);

it('runs the request once and replays its response with Idempotent-Replayed', function (): void {
    $user = user();

    $first = idempotentProbe($user, 'key-1')
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed')
        ->assertJsonPath('request_key', RequestKey::for(ActorKey::of($user), IDEMPOTENCY_PROBE, 'key-1'));

    $replay = idempotentProbe($user, 'key-1')
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertHeader('Location', '/payments/pay_1')
        ->assertHeader('Content-Type', 'application/json');

    expect($replay->getContent())->toBe($first->getContent())
        ->and(IdempotencyProbeRequest::$executions)->toBe(1);
});

it('answers 422 idempotency_key_reused when the key comes back with another body', function (): void {
    $user = user();

    idempotentProbe($user, 'key-1')->assertCreated();

    idempotentProbe($user, 'key-1', ['amount' => 200])
        ->assertStatus(422)
        ->assertJsonPath('type', 'urn:box-office:problem:idempotency_key_reused');

    expect(IdempotencyProbeRequest::$executions)->toBe(1);
});

it('answers 422 idempotency_key_reused when the key comes back with other route parameters', function (): void {
    $user = user();
    test()->actingAs($user);

    test()->deleteJson(route('box-office.test.idempotency.delete', ['thing' => 'a']), ['amount' => 1], ['Idempotency-Key' => 'key-1'])
        ->assertCreated();

    test()->deleteJson(route('box-office.test.idempotency.delete', ['thing' => 'b']), ['amount' => 1], ['Idempotency-Key' => 'key-1'])
        ->assertStatus(422)
        ->assertJsonPath('type', 'urn:box-office:problem:idempotency_key_reused');
});

it('answers 409 idempotency_in_progress with Retry-After while the first request holds the lock', function (): void {
    $user = user();
    lockedProbeKey($user, 'key-1', now());

    idempotentProbe($user, 'key-1')
        ->assertStatus(409)
        ->assertHeader('Retry-After', '1')
        ->assertJsonPath('type', 'urn:box-office:problem:idempotency_in_progress')
        ->assertJsonPath('abandoned', false);

    expect(IdempotencyProbeRequest::$executions)->toBe(0);
});

it('keeps answering 409 for an abandoned lock and never runs the request again', function (): void {
    $user = user();
    lockedProbeKey($user, 'key-1', now()->subSeconds(61));

    idempotentProbe($user, 'key-1')
        ->assertStatus(409)
        ->assertHeader('Retry-After', '1')
        ->assertJsonPath('abandoned', true);

    idempotentProbe($user, 'key-1')->assertStatus(409);

    expect(IdempotencyProbeRequest::$executions)->toBe(0)
        ->and(IdempotencyKeyModel::query()->count())->toBe(1);
});

it('releases the key when the request fails validation, so the client can correct and retry', function (): void {
    $user = user();

    idempotentProbe($user, 'key-1', [])
        ->assertStatus(422)
        ->assertJsonPath('type', 'urn:box-office:problem:validation_error');

    expect(IdempotencyKeyModel::query()->count())->toBe(0);

    idempotentProbe($user, 'key-1')->assertCreated();

    expect(IdempotencyProbeRequest::$executions)->toBe(1);
});

it('releases the key when the request fails authorization', function (): void {
    $user = user();

    idempotentProbe($user, 'key-1', ['amount' => 100, 'forbid' => true])->assertForbidden();

    expect(IdempotencyKeyModel::query()->count())->toBe(0)
        ->and(IdempotencyProbeRequest::$executions)->toBe(0);

    idempotentProbe($user, 'key-1')->assertCreated();
});

it('stores and replays a refusal raised once the request is running', function (): void {
    $user = user();

    $first = idempotentProbe($user, 'key-1', ['amount' => 100, 'domain_error' => true])->assertStatus(422);

    $replay = idempotentProbe($user, 'key-1', ['amount' => 100, 'domain_error' => true])
        ->assertStatus(422)
        ->assertHeader('Idempotent-Replayed', 'true');

    expect($replay->getContent())->toBe($first->getContent())
        ->and(IdempotencyProbeRequest::$executions)->toBe(1);
});

it('scopes keys to the actor', function (): void {
    $first = idempotentProbe(user(), 'shared-key')->assertCreated();
    $second = idempotentProbe(user(), 'shared-key')->assertCreated()->assertHeaderMissing('Idempotent-Replayed');

    expect(IdempotencyProbeRequest::$executions)->toBe(2)
        ->and($second->json('request_key'))->not->toBe($first->json('request_key'));
});

it('scopes keys to the route', function (): void {
    $user = user();

    idempotentProbe($user, 'shared-key')->assertCreated();
    idempotentProbe($user, 'shared-key', route: 'box-office.test.idempotency.other')
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed');

    expect(IdempotencyProbeRequest::$executions)->toBe(2);
});

it('lets requests without a key through when keys are not required', function (): void {
    config()->set('box-office.idempotency.required', false);
    $user = user();

    $first = idempotentProbe($user, null)->assertCreated();
    $second = idempotentProbe($user, null)->assertCreated();

    expect(IdempotencyProbeRequest::$executions)->toBe(2)
        ->and(IdempotencyKeyModel::query()->count())->toBe(0)
        ->and($first->json('request_key'))->toHaveLength(64)
        ->and($second->json('request_key'))->not->toBe($first->json('request_key'));
});

it('leaves other methods alone', function (): void {
    test()->actingAs(user());

    test()->getJson(route('box-office.test.idempotency.show'))->assertOk();

    expect(IdempotencyKeyModel::query()->count())->toBe(0);
});

it('stores the response body encrypted, with the record it created', function (): void {
    $first = idempotentProbe(user(), 'key-1')->assertCreated();

    $record = IdempotencyKeyModel::query()->sole();
    $stored = Tables::db()->table($record->getTable())->where('id', $record->id)->value('response_body');

    expect($stored)->toBeString()->not->toContain('pay_1')
        ->and($record->response_body)->toBe($first->getContent())
        ->and($record->response_status)->toBe(201)
        ->and($record->locked_at)->toBeNull()
        ->and($record->resource_type)->toBe('payment')
        ->and($record->resource_id)->toBe('pay_1')
        ->and($record->expires_at->greaterThan(now()->addHours(23)))->toBeTrue();
});
