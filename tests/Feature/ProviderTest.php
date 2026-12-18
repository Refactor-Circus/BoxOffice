<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use RefactorCircus\BoxOffice\BoxOffice;
use RefactorCircus\BoxOffice\BoxOfficeServiceProvider;
use RefactorCircus\BoxOffice\Domains\Method\Contracts\MethodRemovalGuard;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Services\AllowMethodRemoval;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\BillingAddressResolver;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\PayerResolver;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payer\Services\DefaultBillingAddressResolver;
use RefactorCircus\BoxOffice\Domains\Payer\Services\DefaultPayerResolver;
use RefactorCircus\BoxOffice\Domains\Payment\Contracts\CancelAuthorizer;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Services\DefaultCancelAuthorizer;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Exceptions\CurrencyMismatchException;
use RefactorCircus\BoxOffice\Exceptions\ImmutableRecordException;
use RefactorCircus\BoxOffice\Facades\BoxOffice as BoxOfficeFacade;
use RefactorCircus\BoxOffice\Support\Authorization\BoxOfficeAbilities;
use RefactorCircus\BoxOffice\Support\Encryption\BlindIndex;
use RefactorCircus\BoxOffice\Support\Encryption\KeyRing;
use RefactorCircus\BoxOffice\Support\Problems\Problem;
use RefactorCircus\BoxOffice\Tests\Feature\Operations\RefusingCancelAuthorizer;
use RefactorCircus\BoxOffice\Tests\Fixtures\Methods\KeepsLastMethod;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payers\HouseholdPayerResolver;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payers\OnFileBillingAddress;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Testing\ConfigShape;
use RefactorCircus\Keystone\Testing\FakePermissions;

it('merges its config under box-office', function (): void {
    expect(config('box-office.tables.payments'))->toBe('box_office_payments')
        ->and(config('box-office.routes.prefix'))->toBe('box-office')
        ->and(config('box-office.methods.bank_account.raw_entry'))->toBeFalse()
        ->and(config('box-office.methods.card.server_side_encrypted_fields'))->toBeFalse()
        ->and(config('box-office.follow_ups.status.enabled'))->toBeFalse()
        ->and(config('box-office.gateways.fake.driver'))->toBe('fake')
        ->and(config('box-office.gateways.adyen.driver'))->toBe('adyen');
});

it('shapes its config the way every suite package does', function (): void {
    ConfigShape::assertFollowsSuitePattern('box-office', dirname(__DIR__, 2).'/config/box-office.php');
});

it('defaults to the adyen gateway outside the tests', function (): void {
    $config = require dirname(__DIR__, 2).'/config/box-office.php';

    expect($config['default_gateway'])->toBe('adyen')
        ->and($config['mcp']['writes']['enabled'])->toBeTrue()
        ->and($config['mcp']['web']['route'])->toBe('mcp/box-office');
});

it('registers itself as the box-office package, with authorization', function (): void {
    $package = app(PackageRegistry::class)->get('box-office');

    expect($package->label)->toBe('BoxOffice')
        ->and($package->namespace)->toBe('RefactorCircus\BoxOffice')
        ->and($package->authorization)->toBeTrue();
});

it('defines every ability with a description and its default grants', function (): void {
    $abilities = app(Abilities::class)->all();

    expect(array_keys(array_filter($abilities, fn (string $ability): bool => str_starts_with($ability, 'box-office.'), ARRAY_FILTER_USE_KEY)))
        ->toEqualCanonicalizing(array_keys(BoxOfficeAbilities::ABILITIES))
        ->and($abilities['box-office.payments.create']['grantTo'])->toBe(['admin', 'member'])
        ->and($abilities['box-office.payments.view']['grantTo'])->toBe(['admin', 'member'])
        ->and($abilities['box-office.methods.manage']['grantTo'])->toBe(['admin', 'member'])
        ->and($abilities['box-office.payments.refund']['grantTo'])->toBe(['admin'])
        ->and($abilities['box-office.audit.view']['description'])->not->toBeEmpty()
        ->and(BoxOfficeAbilities::grantTo('box-office.unknown'))->toBe([]);
});

it('reads ability names from the config', function (): void {
    config()->set('box-office.abilities.refund_payment', 'billing.refund');

    expect(BoxOfficeAbilities::name('refund_payment'))->toBe('billing.refund')
        ->and(BoxOfficeAbilities::name('capture_payment'))->toBe('box-office.payments.capture');
});

it('registers the configured policy of every model', function (): void {
    foreach (config('box-office.policies') as $model => $policy) {
        expect(Gate::getPolicyFor($model))->toBeInstanceOf($policy);
    }
});

it('lets payers see their own payments and staff with the ability everyone\'s', function (): void {
    $payer = user();
    $stranger = user();
    $staff = user();
    FakePermissions::install()->grant($staff, 'box-office.payments.view-any')->grant($staff, 'box-office.payments.refund');
    $payment = PaymentModel::factory()->forPayer($payer)->create();

    expect(Gate::forUser($payer)->allows('view', $payment))->toBeTrue()
        ->and(Gate::forUser($payer)->allows('cancel', $payment))->toBeTrue()
        ->and(Gate::forUser($payer)->allows('refund', $payment))->toBeFalse()
        ->and(Gate::forUser($stranger)->allows('view', $payment))->toBeFalse()
        ->and(Gate::forUser($stranger)->allows('cancel', $payment))->toBeFalse()
        ->and(Gate::forUser($staff)->allows('view', $payment))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('refund', $payment))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('capture', $payment))->toBeFalse();
});

it('defers child records to their payment\'s policy', function (): void {
    $payer = user();
    $stranger = user();
    FakePermissions::install();
    $capture = CaptureModel::factory()->for(PaymentModel::factory()->forPayer($payer), 'payment')->create();
    $dispute = DisputeModel::factory()->for($capture->payment, 'payment')->create();

    expect(Gate::forUser($payer)->allows('view', $capture))->toBeTrue()
        ->and(Gate::forUser($stranger)->allows('view', $capture))->toBeFalse()
        ->and(Gate::forUser($payer)->allows('view', $dispute))->toBeTrue()
        ->and(Gate::forUser($payer)->allows('create', [CaptureModel::class, $capture->payment]))->toBeFalse();
});

it('lets payers manage their own methods, and staff anyone\'s', function (): void {
    $payer = user();
    $stranger = user();
    $staff = user();
    FakePermissions::install()
        ->grant($payer, 'box-office.methods.manage')
        ->grant($stranger, 'box-office.methods.manage')
        ->grant($staff, 'box-office.methods.manage-any');
    $method = MethodModel::factory()->for(CustomerModel::factory()->forPayer($payer), 'customer')->create();

    expect(Gate::forUser($payer)->allows('delete', $method))->toBeTrue()
        ->and(Gate::forUser($stranger)->allows('delete', $method))->toBeFalse()
        ->and(Gate::forUser($staff)->allows('delete', $method))->toBeTrue();
});

it('keeps the webhook inbox for operators', function (): void {
    $operator = user();
    FakePermissions::install()->grant($operator, 'box-office.events.view');
    $event = GatewayEventModel::factory()->create();

    expect(Gate::forUser($operator)->allows('view', $event))->toBeTrue()
        ->and(Gate::forUser($operator)->allows('replay', $event))->toBeFalse()
        ->and(Gate::forUser(user())->allows('view', $event))->toBeFalse();
});

it('publishes its config, translations and migrations under their tags', function (string $tag): void {
    expect(ServiceProvider::pathsToPublish(BoxOfficeServiceProvider::class, $tag))->not->toBeEmpty();
})->with(['box-office', 'box-office-config', 'box-office-lang', 'box-office-migrations']);

it('loads its translations under box-office::', function (): void {
    expect(__('box-office::problems.payment_declined'))->toBe('The payment was declined.');
});

it('binds the key ring and blind index, and resolves the facade', function (): void {
    expect(app(KeyRing::class))->toBeInstanceOf(KeyRing::class)
        ->and(app(BlindIndex::class))->toBeInstanceOf(BlindIndex::class)
        ->and(BoxOfficeFacade::getFacadeRoot())->toBeInstanceOf(BoxOffice::class)
        ->and(app(BoxOffice::class))->toBe(app(BoxOffice::class));
});

it('binds each resolver scoped, so the next request or job gets a fresh one from the current config', function (string $contract, string $key, string $default, string $replacement): void {
    $first = app($contract);

    expect($first)->toBeInstanceOf($default)
        ->and(app($contract))->toBe($first);

    config()->set('box-office.resolvers.'.$key, $replacement);

    // Until the scope ends, the request keeps the instance it started with.
    expect(app($contract))->toBe($first);

    app()->forgetScopedInstances();

    expect(app($contract))->toBeInstanceOf($replacement)
        ->and(app($contract))->not->toBe($first);
})->with([
    'payer' => [PayerResolver::class, 'payer', DefaultPayerResolver::class, HouseholdPayerResolver::class],
    'billing address' => [BillingAddressResolver::class, 'billing_address', DefaultBillingAddressResolver::class, OnFileBillingAddress::class],
    'method removal' => [MethodRemovalGuard::class, 'method_removal', AllowMethodRemoval::class, KeepsLastMethod::class],
    'cancel authorizer' => [CancelAuthorizer::class, 'cancel_authorizer', DefaultCancelAuthorizer::class, RefusingCancelAuthorizer::class],
]);

it('answers a failed validation on its own routes with a problem document', function (): void {
    Route::post('box-office/test/problem', fn (Request $request): array => $request->validate(['amount' => ['required', 'integer']]))
        ->name('box-office.test.problem');

    $this->postJson(route('box-office.test.problem'), ['amount' => 'ten'])
        ->assertStatus(422)
        ->assertHeader('Content-Type', Problem::CONTENT_TYPE)
        ->assertJsonPath('type', 'urn:box-office:problem:validation_error')
        ->assertJsonPath('title', 'The request is not valid.')
        ->assertJsonPath('status', 422)
        ->assertJsonStructure(['type', 'title', 'status', 'detail', 'errors' => ['amount']]);
});

it('leaves validation on other routes to Laravel', function (): void {
    Route::post('elsewhere', fn (Request $request): array => $request->validate(['amount' => ['required']]))->name('elsewhere');

    $this->postJson(route('elsewhere'))
        ->assertStatus(422)
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonStructure(['message', 'errors' => ['amount']])
        ->assertJsonMissingPath('type');
});

it('renders its problem exceptions as problem documents, and its others as a message', function (): void {
    Route::post('box-office/test/mismatch', fn () => throw CurrencyMismatchException::between('USD', 'EUR'))->name('box-office.test.mismatch');
    Route::post('box-office/test/immutable', fn () => throw ImmutableRecordException::forModel(new PaymentModel))->name('box-office.test.immutable');

    $this->postJson(route('box-office.test.mismatch'))
        ->assertStatus(422)
        ->assertHeader('Content-Type', Problem::CONTENT_TYPE)
        ->assertExactJson([
            'type' => 'urn:box-office:problem:currency_mismatch',
            'title' => 'The currency does not match.',
            'status' => 422,
            'detail' => 'Amounts in [USD] and [EUR] cannot be combined or compared.',
            'expected_currency' => 'USD',
            'currency' => 'EUR',
        ]);

    $this->postJson(route('box-office.test.immutable'))
        ->assertStatus(409)
        ->assertExactJson(['message' => '[PaymentModel] records are append-only: they cannot be changed or deleted.']);
});

it('titles an untranslated problem type from its name, and keeps the standard members', function (): void {
    $problem = Problem::make('something_odd', 400)->with(['type' => 'spoofed', 'payment' => 'pay_1']);

    expect($problem->toArray())->toBe([
        'type' => 'urn:box-office:problem:something_odd',
        'title' => 'Something odd',
        'status' => 400,
        'payment' => 'pay_1',
    ]);
});
