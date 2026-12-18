<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\MethodSummary;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\PaymentRequest;
use RefactorCircus\BoxOffice\Domains\Method\Actions\SaveMethodAction;
use RefactorCircus\BoxOffice\Domains\Method\Data\SaveMethodData;
use RefactorCircus\BoxOffice\Domains\Method\Models\ConsentModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ChargeOffSessionData;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Initiator;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\SetupFutureUsage;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\StoredCredentialUsage;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Facades\BoxOffice;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use Symfony\Component\HttpFoundation\Response;
use Workbench\App\Models\User;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    $this->payer = user();
});

/**
 * POST payments with a stored method.
 *
 * @param  array<string, mixed>  $extra
 * @return TestResponse<Response>
 */
function payWithStored(User $payer, string $method, array $extra = []): TestResponse
{
    return test()->actingAs($payer)->postJson('/box-office/payments', [
        ...Payments::body(),
        'payment_method' => ['stored' => $method],
        ...$extra,
    ], ['Idempotency-Key' => (string) Str::uuid()]);
}

it('charges a stored method as a subsequent customer-initiated payment', function (): void {
    $method = Payments::method($this->payer, ['agreement' => Agreement::Subscription]);

    payWithStored($this->payer, $method->public_id, ['setup_future_usage' => 'on_session'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.method.id', $method->public_id)
        ->assertJsonPath('data.setup_future_usage', 'none')
        ->assertJsonPath('data.initiator', 'customer')
        ->assertJsonPath('data.stored_credential_usage', 'subsequent');

    $this->gateway->assertAuthorized(fn (PaymentRequest $request): bool => $request->token === $method->token
        && $request->setupFutureUsage === SetupFutureUsage::None
        && $request->storedCredential->initiator === Initiator::Customer
        && $request->storedCredential->usage === StoredCredentialUsage::Subsequent
        && $request->storedCredential->agreement === Agreement::Subscription
        && $request->storedCredential->networkTransactionReference === null);

    expect(MethodModel::query()->count())->toBe(1);
});

it('refuses a stored method that is not usable, under payment_method', function (Closure $make, string $message): void {
    $method = $make($this->payer);

    payWithStored($this->payer, $method->public_id)
        ->assertUnprocessable()
        ->assertJsonPath('errors.payment_method.0', $message);

    $this->gateway->assertNothingSent();
    expect(PaymentModel::query()->count())->toBe(0);
})->with([
    'another payer\'s' => [fn (User $payer): MethodModel => Payments::method(user()), 'The selected payment method does not exist.'],
    'disabled' => [fn (User $payer): MethodModel => Payments::method($payer, ['disabled_at' => now()]), 'The selected payment method is disabled.'],
    'removed' => [fn (User $payer): MethodModel => tap(Payments::method($payer), fn (MethodModel $method): ?bool => $method->delete()), 'The selected payment method was removed.'],
    'expired' => [fn (User $payer): MethodModel => Payments::method($payer, ['exp_month' => 1, 'exp_year' => 2020]), 'The selected card has expired.'],
    'from another merchant account' => [fn (User $payer): MethodModel => MethodModel::factory()->forPayer($payer)->create(), 'The selected payment method cannot be used with this gateway.'],
]);

it('refuses an unknown stored method', function (): void {
    payWithStored($this->payer, 'pm_missing')
        ->assertUnprocessable()
        ->assertJsonPath('errors.payment_method.0', 'The selected payment method does not exist.');
});

it('saves the method and records the consent when the payer asks', function (): void {
    payWithStored($this->payer, 'unused', [
        'payment_method' => ['gateway_payload' => ['type' => 'scheme', 'brand' => 'mc', 'last_four' => '4444']],
        'setup_future_usage' => 'off_session',
        'consent' => ['notice_version' => 'v3', 'notice_text' => 'Save my card for later.'],
        'billing_address' => ['line1' => '1 Main St', 'city' => 'Springfield', 'postal_code' => '12345', 'country' => 'US'],
    ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.agreement', 'unscheduled')
        ->assertJsonPath('data.stored_credential_usage', 'first')
        ->assertJsonPath('data.method.brand', 'mc')
        ->assertJsonPath('data.method.last_four', '4444');

    $payment = PaymentModel::query()->sole();
    $method = MethodModel::query()->sole();
    $consent = ConsentModel::query()->sole();

    expect($payment->method_id)->toBe($method->id)
        ->and($method->agreement)->toBe(Agreement::Unscheduled)
        ->and($method->network_transaction_reference)->not->toBeNull()
        ->and($method->billing_address)->toMatchArray(['line1' => '1 Main St'])
        ->and($consent->payment_id)->toBe($payment->id)
        ->and($consent->notice_version)->toBe('v3')
        ->and($consent->token_hash)->toBe($method->token_hash)
        ->and($consent->source)->toBe('checkout');

    $this->gateway->assertAuthorized(fn (PaymentRequest $request): bool => $request->storedCredential->usage === StoredCredentialUsage::First
        && $request->storedCredential->agreement === Agreement::Unscheduled);
});

it('saves nothing when the payment is not secured', function (): void {
    $this->gateway->authorizeReturns(GatewayResult::refused('refused'));

    payWithStored($this->payer, 'unused', [
        'payment_method' => ['gateway_payload' => ['type' => 'scheme']],
        'setup_future_usage' => 'on_session',
    ])->assertStatus(402);

    expect(MethodModel::query()->count())->toBe(0)
        ->and(ConsentModel::query()->count())->toBe(0);
});

it('dedupes a saved method by its token and its fingerprint, and never saves a disabled token again', function (): void {
    $customer = Payments::customer($this->payer);
    $save = fn (string $token, string $fingerprint): ?MethodModel => app(SaveMethodAction::class)->execute($customer, SaveMethodData::fromGateway(
        $token,
        new MethodSummary(type: 'card', brand: 'visa', lastFour: '4242', expiryMonth: 12, expiryYear: 2030, fingerprint: $fingerprint),
        null,
        Agreement::CardOnFile,
        null,
    ));

    $first = $save('tok_1', 'fp_1');

    expect($save('tok_1', 'fp_1')?->id)->toBe($first?->id)
        ->and($save('tok_2', 'fp_1')?->id)->toBe($first?->id)
        ->and(MethodModel::query()->count())->toBe(1);

    $first?->forceFill(['disabled_at' => now()])->save();

    expect($save('tok_1', 'fp_1'))->toBeNull()
        ->and($save('tok_3', 'fp_1')?->id)->not->toBe($first?->id)
        ->and(MethodModel::query()->count())->toBe(2);
});

it('charges a stored method off-session under its agreement, once per idempotency key', function (): void {
    $method = Payments::method($this->payer, ['agreement' => Agreement::Subscription, 'network_transaction_reference' => 'NTR-777']);
    $data = new ChargeOffSessionData('invoice', ['invoices' => ['INV-1']], $method->public_id, Agreement::Subscription, 'renewal-2026-12');

    $payment = BoxOffice::chargeOffSession($data);

    expect($payment->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->initiator)->toBe(Initiator::Merchant)
        ->and($payment->actor_type)->toBeNull()
        ->and(BoxOffice::chargeOffSession($data)->id)->toBe($payment->id);

    $this->gateway->assertAuthorizedTimes(1);
    $this->gateway->assertAuthorized(fn (PaymentRequest $request): bool => $request->storedCredential->initiator === Initiator::Merchant
        && $request->storedCredential->usage === StoredCredentialUsage::Subsequent
        && $request->storedCredential->networkTransactionReference === 'NTR-777');
});

it('refuses an off-session charge the method was not saved for', function (Agreement $saved, Agreement $asked): void {
    $method = Payments::method($this->payer, ['agreement' => $saved]);

    expect(fn (): PaymentModel => BoxOffice::chargeOffSession(new ChargeOffSessionData('invoice', ['invoices' => ['INV-1']], $method->public_id, $asked, 'k')))
        ->toThrow(ValidationException::class);

    $this->gateway->assertNothingSent();
})->with([
    'card on file' => [Agreement::CardOnFile, Agreement::CardOnFile],
    'another agreement' => [Agreement::Unscheduled, Agreement::Subscription],
]);
