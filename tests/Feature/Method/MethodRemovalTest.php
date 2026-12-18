<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\DisablesTokens;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeGateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Facades\BoxOffice;
use RefactorCircus\BoxOffice\Tests\Fixtures\Methods\KeepsLastMethod;
use RefactorCircus\BoxOffice\Tests\Fixtures\Methods\Methods;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Symfony\Component\HttpFoundation\Response;
use Workbench\App\Models\User;

beforeEach(function (): void {
    $this->gateway = BoxOffice::fake();
    $this->payer = user();
    KeepsLastMethod::$asked = null;
});

/**
 * `DELETE methods/{method}` as the user.
 *
 * @return TestResponse<Response>
 */
function removeMethod(User $user, MethodModel $method, ?string $key = null): TestResponse
{
    return test()->actingAs($user)->deleteJson(route('box-office.methods.destroy', $method->public_id), [], ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
}

it('disables the token at the gateway, then removes the method', function (): void {
    $method = Payments::method($this->payer);
    $reference = CustomerModel::query()->sole()->reference;

    removeMethod($this->payer, $method)->assertNoContent();

    $this->gateway->assertTokenDisabled(fn (string $token, string $customerReference): bool => $token === $method->token && $customerReference === $reference);

    $removed = MethodModel::query()->withTrashed()->sole();

    expect($removed->trashed())->toBeTrue()
        ->and($removed->disabled_at)->not->toBeNull();

    removeMethod($this->payer, $method)->assertNotFound();
});

it('leaves the method in place and answers 503 when the token cannot be disabled', function (Throwable $failure): void {
    $method = Payments::method($this->payer);
    $this->gateway->disableTokenReturns($failure);

    removeMethod($this->payer, $method)
        ->assertStatus(503)
        ->assertJsonPath('type', 'urn:box-office:problem:gateway_unavailable');

    $method->refresh();

    expect($method->trashed())->toBeFalse()
        ->and($method->disabled_at)->toBeNull();
})->with([
    'unavailable' => [GatewayUnavailableException::failed('fake', 'disable the token')],
    'failed after sending' => [new RuntimeException('connection reset')],
]);

it('removes without calling the gateway when disabling on delete is off or unsupported', function (Closure $configure): void {
    $configure($this->gateway);
    $method = Payments::method($this->payer);

    removeMethod($this->payer, $method)->assertNoContent();

    $this->gateway->assertNotSent('disableToken');

    expect(MethodModel::query()->withTrashed()->sole()->trashed())->toBeTrue()
        ->and(MethodModel::query()->withTrashed()->sole()->disabled_at)->toBeNull();
})->with([
    'disable_on_delete off' => [fn (FakeGateway $gateway): mixed => config()->set('box-office.methods.disable_on_delete', false)],
    'gateway cannot disable tokens' => [fn (FakeGateway $gateway): FakeGateway => $gateway->withoutCapability(DisablesTokens::class)],
]);

it('does not disable a token a token event already disabled', function (): void {
    $method = Payments::method($this->payer, ['disabled_at' => now()->subDay()]);

    removeMethod($this->payer, $method)->assertNoContent();

    $this->gateway->assertNotSent('disableToken');
});

it('asks the bound removal guard, with the payer\'s other usable methods', function (): void {
    config()->set('box-office.resolvers.method_removal', KeepsLastMethod::class);
    $only = Payments::method($this->payer);

    removeMethod($this->payer, $only)
        ->assertUnprocessable()
        ->assertJsonPath('errors.method.0', 'This payment method cannot be removed.');

    $this->gateway->assertNothingSent();
    expect($only->refresh()->trashed())->toBeFalse()
        ->and(KeepsLastMethod::$asked['payer']->id)->toBe((string) $this->payer->getKey())
        ->and(KeepsLastMethod::$asked['remaining'])->toHaveCount(0);

    $second = Payments::method($this->payer);
    Payments::method($this->payer, ['disabled_at' => now()]);

    removeMethod($this->payer, $only)->assertNoContent();

    expect(KeepsLastMethod::$asked['remaining']->pluck('id')->all())->toBe([$second->id]);
});

it('replays a repeated delete without disabling twice', function (): void {
    $method = Payments::method($this->payer);

    removeMethod($this->payer, $method, 'delete-1')->assertNoContent();
    removeMethod($this->payer, $method, 'delete-1')->assertNoContent()->assertHeader('Idempotent-Replayed', 'true');

    expect($this->gateway->sent('disableToken'))->toHaveCount(1);
});

it('never saves the removed token again for the payer', function (): void {
    $method = Payments::method($this->payer);
    removeMethod($this->payer, $method)->assertNoContent();

    $this->gateway->setupReturns(GatewayResult::authorised(token: $method->token));

    Methods::setUp($this->payer, Methods::body())
        ->assertStatus(402)
        ->assertJsonPath('setup.failure.code', 'token_disabled');

    expect(MethodModel::query()->count())->toBe(0);
});

describe('with authorization on', function (): void {
    beforeEach(function (): void {
        config()->set('box-office.authorization.enabled', true);
        $this->permissions = FakePermissions::install();
        $this->other = user();

        foreach ([$this->payer, $this->other] as $user) {
            $this->permissions->grant($user, 'box-office.methods.manage');
        }
    });

    it('lets only the payer, or manage-any, remove a method', function (): void {
        $method = Payments::method($this->payer);

        removeMethod($this->other, $method)->assertForbidden();
        $this->gateway->assertNothingSent();

        $this->permissions->grant($this->other, 'box-office.methods.manage-any');

        removeMethod($this->other, $method)->assertNoContent();
    });

    it('lists only the caller\'s own methods, and another payer\'s with manage-any', function (): void {
        $mine = Payments::method($this->payer);
        $theirs = Payments::method($this->other);

        $this->actingAs($this->payer)->getJson(route('box-office.methods.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->public_id);

        $query = ['payer_type' => 'user', 'payer_id' => (string) $this->other->getKey()];

        $this->actingAs($this->payer)->getJson(route('box-office.methods.index', $query))->assertForbidden();

        $this->permissions->grant($this->payer, 'box-office.methods.manage-any');

        $this->actingAs($this->payer)->getJson(route('box-office.methods.index', $query))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $theirs->public_id);
    });
});

it('lists the payer\'s methods, disabled ones marked and removed ones left out, never a token', function (): void {
    $disabled = Payments::method($this->payer, ['disabled_at' => now()]);
    $removed = Payments::method($this->payer);
    $removed->delete();
    $bank = Payments::method($this->payer, ['type' => 'bank_account', 'bank_name' => 'First Bank', 'account_type' => 'checking']);

    $response = $this->actingAs($this->payer)->getJson(route('box-office.methods.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonMissingPath('data.0.token')
        ->assertJsonMissingPath('data.0.token_hash')
        ->assertJsonMissingPath('data.0.fingerprint')
        ->assertJsonMissingPath('data.0.billing_address');

    $byId = collect($response->json('data'))->keyBy('id');

    expect($byId[$disabled->public_id]['disabled'])->toBeTrue()
        ->and($byId[$bank->public_id]['bank_name'])->toBe('First Bank')
        ->and($byId->has($removed->public_id))->toBeFalse();

    $this->actingAs($this->payer)->getJson(route('box-office.methods.index', ['type' => 'bank_account']))
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $bank->public_id);
});
