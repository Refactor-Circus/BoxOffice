<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\SetsUpMethods;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\ConfirmRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\MethodSummary;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\NextAction;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\SetupRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\NextActionType;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Domains\Method\Enums\SetupStatus;
use RefactorCircus\BoxOffice\Domains\Method\Models\ConsentModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Facades\BoxOffice;
use RefactorCircus\BoxOffice\Support\Encryption\BlindIndex;
use RefactorCircus\BoxOffice\Tests\Fixtures\Methods\Methods;
use RefactorCircus\Keystone\Testing\FakePermissions;

beforeEach(function (): void {
    $this->gateway = BoxOffice::fake();
    $this->payer = user();
});

it('saves a method and answers 201 with it, recording the consent', function (): void {
    $this->gateway->setupReturns(GatewayResult::authorised('PSP-SETUP', token: 'tok_saved', method: new MethodSummary(brand: 'mc', lastFour: '4444', expiryMonth: 3, expiryYear: 2031, funding: 'debit', fingerprint: 'fp_1', networkToken: true, issuerCountry: 'GB'), networkTransactionReference: 'NTR-1'));

    $response = Methods::setUp($this->payer, Methods::body(['agreement' => 'unscheduled', 'label' => 'Work card', 'currency' => 'EUR']))
        ->assertCreated()
        ->assertJsonPath('data.type', 'card')
        ->assertJsonPath('data.brand', 'mc')
        ->assertJsonPath('data.last_four', '4444')
        ->assertJsonPath('data.expiry_month', 3)
        ->assertJsonPath('data.expiry_year', 2031)
        ->assertJsonPath('data.funding', 'debit')
        ->assertJsonPath('data.issuer_country', 'GB')
        ->assertJsonPath('data.network_token', true)
        ->assertJsonPath('data.agreement', 'unscheduled')
        ->assertJsonPath('data.label', 'Work card')
        ->assertJsonPath('data.gateway', 'fake')
        ->assertJsonPath('data.disabled', false)
        ->assertJsonMissingPath('data.token')
        ->assertJsonMissingPath('data.fingerprint');

    $method = MethodModel::query()->where('public_id', $response->json('data.id'))->firstOrFail();
    $setup = MethodSetupModel::query()->sole();
    $customer = CustomerModel::query()->sole();

    expect($method->token)->toBe('tok_saved')
        ->and($method->token_hash)->toBe(app(BlindIndex::class)->hash('tok_saved'))
        ->and($method->network_transaction_reference)->toBe('NTR-1')
        ->and($method->agreement)->toBe(Agreement::Unscheduled)
        ->and($setup->status)->toBe(SetupStatus::Succeeded)
        ->and($setup->method_id)->toBe($method->id)
        ->and($setup->reference)->toBe('PSP-SETUP');

    $this->gateway->assertSetUp(fn (SetupRequest $request, string $key): bool => $key === $setup->public_id
        && $request->merchantReference === $setup->public_id
        && $request->customerReference === $customer->reference
        && $request->currency->code === 'EUR'
        && $request->agreement === Agreement::Unscheduled
        && $request->methodPayload === ['type' => 'scheme', 'brand' => 'visa']);

    $consent = ConsentModel::query()->sole();

    expect($consent->method_setup_id)->toBe($setup->id)
        ->and($consent->payment_id)->toBeNull()
        ->and($consent->source)->toBe('method_setup')
        ->and($consent->granted)->toBeTrue()
        ->and($consent->agreement)->toBe(Agreement::Unscheduled)
        ->and($consent->notice_version)->toBe('v3')
        ->and($consent->notice_text)->toBe('Save this card for later purchases.')
        ->and($consent->ip_address)->toBe('127.0.0.1')
        ->and($consent->user_agent)->toBe('Symfony')
        ->and($consent->token_hash)->toBe($method->token_hash)
        ->and($consent->reference)->toBe('PSP-SETUP')
        ->and($consent->payer_id)->toBe((string) $this->payer->getKey());
});

it('answers 202 while 3-D Secure is needed, then saves the method on confirm', function (): void {
    $this->gateway
        ->setupReturns(GatewayResult::actionRequired(new NextAction(NextActionType::ThreeDsChallenge, ['token' => 'challenge']), 'PSP-3DS'))
        ->confirmReturns(GatewayResult::authorised('PSP-3DS', token: 'tok_after_3ds', method: new MethodSummary(lastFour: '1111')));

    $setupId = Methods::setUp($this->payer, Methods::body())
        ->assertAccepted()
        ->assertJsonPath('data.status', 'requires_action')
        ->assertJsonPath('data.next_action.type', 'three_ds_challenge')
        ->assertJsonPath('data.next_action.client_payload.token', 'challenge')
        ->assertJsonPath('data.method', null)
        ->json('data.id');

    expect(MethodModel::query()->count())->toBe(0)
        ->and(ConsentModel::query()->count())->toBe(0);

    $this->actingAs($this->payer)->getJson(route('box-office.method-setups.show', $setupId))
        ->assertOk()
        ->assertJsonPath('data.status', 'requires_action');

    $this->actingAs($this->payer)
        ->postJson(route('box-office.method-setups.confirm', $setupId), ['payload' => ['threeDSResult' => 'abc']], ['Idempotency-Key' => 'confirm-1'])
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.next_action', null)
        ->assertJsonPath('data.method.last_four', '1111');

    $this->gateway->assertConfirmed(fn (ConfirmRequest $request, string $key): bool => $request->merchantReference === $setupId
        && $request->reference === 'PSP-3DS'
        && $request->payload === ['threeDSResult' => 'abc']
        && str_starts_with($key, $setupId.':confirm:')
        && strlen($key) <= 64);

    expect(MethodModel::query()->sole()->token)->toBe('tok_after_3ds')
        ->and(ConsentModel::query()->sole()->source)->toBe('method_setup');

    $this->actingAs($this->payer)
        ->postJson(route('box-office.method-setups.confirm', $setupId), ['payload' => ['threeDSResult' => 'abc']], ['Idempotency-Key' => 'confirm-2'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.setup.0', 'The method setup is not waiting for an action.');
});

it('puts a setup back in requires_action when the confirmation never reached the gateway', function (): void {
    $this->gateway
        ->setupReturns(GatewayResult::actionRequired(new NextAction(NextActionType::Redirect, ['url' => 'https://bank.example/3ds'])))
        ->confirmReturns(GatewayUnavailableException::notSent('fake'));

    $setupId = Methods::setUp($this->payer, Methods::body())->assertAccepted()->json('data.id');

    $this->actingAs($this->payer)
        ->postJson(route('box-office.method-setups.confirm', $setupId), ['payload' => ['redirectResult' => 'x']], ['Idempotency-Key' => 'confirm-1'])
        ->assertStatus(503)
        ->assertJsonPath('type', 'urn:box-office:problem:gateway_unavailable');

    $setup = MethodSetupModel::query()->sole();

    expect($setup->status)->toBe(SetupStatus::RequiresAction)
        ->and($setup->next_action)->toBe(['type' => 'redirect', 'client_payload' => ['url' => 'https://bank.example/3ds']]);
});

it('returns the method already saved for the same card fingerprint', function (): void {
    $summary = new MethodSummary(lastFour: '4242', expiryMonth: 12, expiryYear: 2030, fingerprint: 'fp_same');
    $this->gateway->setupReturns(
        GatewayResult::authorised(token: 'tok_first', method: $summary),
        GatewayResult::authorised(token: 'tok_second', method: $summary),
    );

    $first = Methods::setUp($this->payer, Methods::body())->assertCreated()->json('data.id');
    $second = Methods::setUp($this->payer, Methods::body())->assertCreated()->json('data.id');

    expect($second)->toBe($first)
        ->and(MethodModel::query()->count())->toBe(1)
        ->and(MethodModel::query()->sole()->token)->toBe('tok_first')
        ->and(MethodSetupModel::query()->where('status', SetupStatus::Succeeded)->count())->toBe(2)
        ->and(ConsentModel::query()->count())->toBe(2);
});

it('returns the method already saved with the same token, taking its newer expiry', function (): void {
    $this->gateway->setupReturns(
        GatewayResult::authorised(token: 'tok_same', method: new MethodSummary(expiryMonth: 1, expiryYear: 2030, fingerprint: 'fp_a')),
        GatewayResult::authorised(token: 'tok_same', method: new MethodSummary(expiryMonth: 6, expiryYear: 2033, fingerprint: 'fp_b')),
    );

    $first = Methods::setUp($this->payer, Methods::body())->assertCreated()->json('data.id');

    Methods::setUp($this->payer, Methods::body())
        ->assertCreated()
        ->assertJsonPath('data.id', $first)
        ->assertJsonPath('data.expiry_year', 2033);

    expect(MethodModel::query()->count())->toBe(1);
});

it('never saves a token that was removed or disabled again', function (string $state): void {
    $customer = CustomerModel::factory()->forPayer($this->payer)->create(['gateway' => 'fake', 'merchant_account' => '', 'environment' => 'test']);
    $old = MethodModel::factory()->create(['customer_id' => $customer->id, 'token' => 'tok_gone', 'disabled_at' => $state === 'disabled' ? now() : null]);

    if ($state === 'removed') {
        $old->delete();
    }

    $this->gateway->setupReturns(GatewayResult::authorised(token: 'tok_gone'));

    Methods::setUp($this->payer, Methods::body())
        ->assertStatus(402)
        ->assertJsonPath('type', 'urn:box-office:problem:method_declined')
        ->assertJsonPath('setup.status', 'failed')
        ->assertJsonPath('setup.failure.code', 'token_disabled');

    expect(MethodModel::query()->withTrashed()->count())->toBe(1)
        ->and(ConsentModel::query()->count())->toBe(0);
})->with(['removed', 'disabled']);

it('answers 402 when the gateway refuses the method', function (): void {
    $this->gateway->setupReturns(GatewayResult::refused('2', 'Refused'));

    Methods::setUp($this->payer, Methods::body())
        ->assertStatus(402)
        ->assertJsonPath('type', 'urn:box-office:problem:method_declined')
        ->assertJsonPath('setup.status', 'failed')
        ->assertJsonPath('setup.failure.code', '2');

    expect(MethodModel::query()->count())->toBe(0);
});

it('answers 503 when nothing reached the gateway', function (GatewayResult|Throwable $answer): void {
    $this->gateway->setupReturns($answer);

    Methods::setUp($this->payer, Methods::body())
        ->assertStatus(503)
        ->assertJsonPath('type', 'urn:box-office:problem:gateway_unavailable')
        ->assertJsonPath('setup.failure.code', 'gateway_unavailable');

    expect(MethodSetupModel::query()->sole()->status)->toBe(SetupStatus::Failed);
})->with([
    'not sent' => [GatewayResult::notSent()],
    'unavailable' => [GatewayUnavailableException::notSent('fake')],
]);

it('keeps a setup processing when the outcome is unknown or the token is still to come', function (GatewayResult|Throwable $answer): void {
    $this->gateway->setupReturns($answer);

    Methods::setUp($this->payer, Methods::body())
        ->assertAccepted()
        ->assertJsonPath('data.status', 'processing');

    expect(MethodModel::query()->count())->toBe(0);
})->with([
    'pending' => [GatewayResult::pending('PSP-1')],
    'unknown' => [GatewayResult::unknown('timeout')],
    'exception after sending' => [new RuntimeException('connection reset')],
    'authorised without a token' => [GatewayResult::authorised('PSP-1')],
]);

it('replays a repeated request, and never sets up twice for one key', function (): void {
    $first = Methods::setUp($this->payer, Methods::body(), 'setup-key')->assertCreated();

    Methods::setUp($this->payer, Methods::body(), 'setup-key')
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('data.id', $first->json('data.id'));

    // The key store forgot it; the setup's request key still finds it.
    IdempotencyKeyModel::query()->delete();

    Methods::setUp($this->payer, Methods::body(), 'setup-key')
        ->assertCreated()
        ->assertJsonPath('data.id', $first->json('data.id'));

    expect($this->gateway->sent('setup'))->toHaveCount(1)
        ->and(MethodSetupModel::query()->count())->toBe(1);
});

it('answers operation_not_supported when the gateway cannot set up methods', function (): void {
    $this->gateway->withoutCapability(SetsUpMethods::class);

    Methods::setUp($this->payer, Methods::body())
        ->assertUnprocessable()
        ->assertJsonPath('type', 'urn:box-office:problem:operation_not_supported');

    expect(MethodSetupModel::query()->count())->toBe(0);
});

it('refuses a method type that is switched off', function (): void {
    config()->set('box-office.methods.card.enabled', false);

    Methods::setUp($this->payer, Methods::body())
        ->assertUnprocessable()
        ->assertJsonPath('errors.type.0', 'Cards are not accepted.');

    $this->gateway->assertNothingSent();
});

it('limits how often one caller saves a method', function (): void {
    config()->set('box-office.limits.methods_per_minute', 1);

    Methods::setUp($this->payer, Methods::body())->assertCreated();

    Methods::setUp($this->payer, Methods::body())
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertJsonPath('type', 'urn:box-office:problem:rate_limited');
});

it('limits one caller to 20 methods an hour, beside 5 a minute', function (): void {
    foreach (range(1, 4) as $minute) {
        foreach (range(1, 5) as $setup) {
            Methods::setUp($this->payer, Methods::body())->assertCreated();
        }

        $this->travel(61)->seconds();
    }

    Methods::setUp($this->payer, Methods::body())
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertJsonPath('type', 'urn:box-office:problem:rate_limited');

    $this->travel(1)->hours();

    Methods::setUp($this->payer, Methods::body())->assertCreated();
});

it('forbids showing or confirming another payer\'s setup', function (): void {
    config()->set('box-office.authorization.enabled', true);
    $permissions = FakePermissions::install();
    $other = user();

    foreach ([$this->payer, $other] as $user) {
        $permissions->grant($user, 'box-office.methods.manage');
    }

    $this->gateway->setupReturns(GatewayResult::actionRequired(new NextAction(NextActionType::ThreeDsFingerprint)));
    $setupId = Methods::setUp($this->payer, Methods::body())->assertAccepted()->json('data.id');

    $this->actingAs($other)->getJson(route('box-office.method-setups.show', $setupId))->assertForbidden();
    $this->actingAs($other)
        ->postJson(route('box-office.method-setups.confirm', $setupId), ['payload' => ['x' => 'y']], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertForbidden();

    $this->actingAs(user())->postJson(route('box-office.methods.store'), Methods::body(), ['Idempotency-Key' => 'no-ability'])->assertForbidden();
});
