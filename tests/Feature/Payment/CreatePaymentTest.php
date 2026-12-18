<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\NextAction;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\PaymentRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\NextActionType;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Domains\Payable\Data\PayableLine;
use RefactorCircus\BoxOffice\Domains\Payable\Data\PreparedPayable;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCreatedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCreatingActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentSucceededActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Exceptions\PaymentOutcomeUnknownException;
use RefactorCircus\BoxOffice\Domains\Payment\Models\ClaimModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\InvoicePayable;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payers\HouseholdPayerResolver;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payers\OnFileBillingAddress;
use Symfony\Component\HttpFoundation\Response;
use Workbench\App\Models\User;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    $this->payer = user();
});

/**
 * POST payments as the payer, with a fresh Idempotency-Key unless given.
 *
 * @param  array<string, mixed>  $body
 * @return TestResponse<Response>
 */
function createPayment(User $payer, array $body, ?string $key = null): TestResponse
{
    return test()->actingAs($payer)->postJson('/box-office/payments', $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
}

it('takes an automatically captured payment and answers 201', function (): void {
    Event::fake([PaymentCreatingActionEvent::class, PaymentCreatedActionEvent::class, PaymentSucceededActionEvent::class]);

    $response = createPayment($this->payer, Payments::body(['INV-1', 'INV-2']))
        ->assertCreated()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.amount', ['value' => 5250, 'currency' => 'USD'])
        ->assertJsonPath('data.amount_captured', ['value' => 5250, 'currency' => 'USD'])
        ->assertJsonPath('data.method.brand', 'visa')
        ->assertJsonPath('data.lines.0.key', 'INV-1')
        ->assertJsonPath('data.lines.0.display', ['invoice' => 'INV-1'])
        ->assertJsonPath('data.next_action', null)
        ->assertJsonMissingPath('data.request_key');

    $payment = PaymentModel::query()->sole();

    expect($response->json('data.id'))->toBe($payment->public_id)
        ->and($payment->payer_type)->toBe('user')
        ->and(ClaimModel::query()->where('payment_id', $payment->id)->pluck('payable_key')->all())->toEqualCanonicalizing(['INV-1', 'INV-2'])
        ->and(InvoicePayable::called())->toBe(['reserve', 'secured'])
        ->and(FollowUpModel::query()->where('payment_id', $payment->id)->pluck('name')->all())->toBe(['receipt']);

    $this->gateway->assertAuthorized(fn (PaymentRequest $request, string $key): bool => $key === $payment->public_id
        && $request->amount->minor === 5250
        && $request->merchantReference === $payment->merchant_reference);

    Event::assertDispatched(PaymentCreatingActionEvent::class);
    Event::assertDispatched(PaymentCreatedActionEvent::class);
    Event::assertDispatched(PaymentSucceededActionEvent::class, fn (PaymentSucceededActionEvent $event): bool => $event->receipt->amount->minor === 5250
        && count($event->receipt->lines) === 2);
});

it('holds a manually captured payment for capture', function (): void {
    createPayment($this->payer, Payments::body(type: 'manual'))
        ->assertCreated()
        ->assertJsonPath('data.status', 'requires_capture')
        ->assertJsonPath('data.capture_method', 'manual')
        ->assertJsonPath('data.amount_capturable.value', 1250)
        ->assertJsonPath('data.amount_captured.value', 0);

    expect(InvoicePayable::called())->toBe(['reserve', 'secured']);
});

it('lets the caller ask for a manual capture', function (): void {
    createPayment($this->payer, Payments::body(extra: ['capture_method' => 'manual']))
        ->assertCreated()
        ->assertJsonPath('data.status', 'requires_capture');
});

it('answers 402 with the payment when the gateway refuses it, and releases its claims', function (): void {
    Event::fake([PaymentFailedActionEvent::class]);
    $this->gateway->authorizeReturns(GatewayResult::refused('insufficient_funds', 'Not enough funds.'));

    createPayment($this->payer, Payments::body())
        ->assertStatus(402)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('type', 'urn:box-office:problem:payment_declined')
        ->assertJsonPath('payment.status', 'failed')
        ->assertJsonPath('payment.failure.code', 'insufficient_funds');

    expect(ClaimModel::query()->count())->toBe(0)
        ->and(InvoicePayable::called())->toBe(['reserve', 'fail']);

    Event::assertDispatched(PaymentFailedActionEvent::class);

    // The invoice can be paid again.
    createPayment($this->payer, Payments::body())->assertCreated();
});

it('fails the payment with gateway_unavailable when nothing reached the gateway', function (GatewayResult|Throwable $answer): void {
    $this->gateway->authorizeReturns($answer);

    createPayment($this->payer, Payments::body())
        ->assertStatus(503)
        ->assertJsonPath('type', 'urn:box-office:problem:gateway_unavailable')
        ->assertJsonPath('payment.status', 'failed')
        ->assertJsonPath('payment.failure.code', 'gateway_unavailable');

    expect(ClaimModel::query()->count())->toBe(0)
        ->and(PaymentModel::query()->sole()->failure_code)->toBe('gateway_unavailable');
})->with([
    'not sent' => fn (): GatewayResult => GatewayResult::notSent(),
    'unavailable' => fn (): GatewayUnavailableException => GatewayUnavailableException::notSent('fake'),
]);

it('records an unknown outcome when the gateway call fails after sending, and reports only the public id', function (): void {
    Exceptions::fake();
    $this->gateway->authorizeReturns(new RuntimeException('socket closed; card 4111111111111111'));

    createPayment($this->payer, Payments::body())
        ->assertCreated()
        ->assertJsonPath('data.status', 'unknown');

    $payment = PaymentModel::query()->sole();

    expect(ClaimModel::query()->count())->toBe(1);

    Exceptions::assertReported(fn (PaymentOutcomeUnknownException $exception): bool => $exception->paymentId === $payment->public_id
        && $exception->getPrevious() === null
        && ! str_contains($exception->getMessage(), '4111'));
});

it('waits in processing for a pending answer', function (): void {
    $this->gateway->authorizeReturns(GatewayResult::pending('PSP-1'));

    createPayment($this->payer, Payments::body())
        ->assertCreated()
        ->assertJsonPath('data.status', 'processing')
        ->assertJsonPath('data.reference', 'PSP-1');

    expect(InvoicePayable::called())->toBe(['reserve']);
});

it('refuses a second payment for a line another payment holds', function (): void {
    $this->gateway->authorizeReturns(GatewayResult::pending());

    createPayment($this->payer, Payments::body(['INV-1']))->assertCreated();

    createPayment($this->payer, Payments::body(['INV-2', 'INV-1']))
        ->assertUnprocessable()
        ->assertJsonPath('type', 'urn:box-office:problem:validation_error')
        ->assertJsonPath('errors.payable.0', 'An invoice is already being paid.');

    expect(PaymentModel::query()->count())->toBe(1)
        ->and(ClaimModel::query()->count())->toBe(1);
});

it('refuses the payable\'s own validation and unknown payable types under their fields', function (): void {
    createPayment($this->payer, Payments::body(['INV-404']))
        ->assertUnprocessable()
        ->assertJsonPath('errors', ['payable.invoices' => ['An invoice is not open.']]);

    createPayment($this->payer, Payments::body(type: 'subscription'))
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('payable_type', 'errors');

    createPayment($this->payer, Payments::body(invoices: []))
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('payable.invoices', 'errors');

    $this->gateway->assertNothingSent();
});

it('refuses card data anywhere in the request, without echoing it', function (array $body, string $field): void {
    $response = createPayment($this->payer, [...Payments::body(), ...$body])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor($field, 'errors');

    expect($response->getContent())->not->toContain('4111111111111111');
    $this->gateway->assertNothingSent();
})->with([
    'in the gateway payload' => [['payment_method' => ['gateway_payload' => ['type' => 'scheme', 'number' => '4111111111111111']]], 'payment_method'],
    'nested deeper' => [['payment_method' => ['gateway_payload' => ['card' => ['card_number' => '4111111111111111']]]], 'payment_method'],
    'at the top level' => [['cvc' => '123', 'card_number' => '4111111111111111'], 'card_number'],
    'in the payable' => [['payable' => ['invoices' => ['INV-1'], 'expiry_month' => '12']], 'payable'],
]);

it('sends an allowed return URL with the payment reference, and refuses others', function (): void {
    $this->gateway->authorizeReturns(GatewayResult::actionRequired(new NextAction(NextActionType::Redirect, ['url' => 'https://bank.example/3ds'])));

    createPayment($this->payer, Payments::body(extra: ['return_url' => 'https://shop.example.com/checkout/done?step=2']))
        ->assertCreated()
        ->assertJsonPath('data.status', 'requires_action')
        ->assertJsonPath('data.next_action.type', 'redirect');

    $payment = PaymentModel::query()->sole();

    $this->gateway->assertAuthorized(fn (PaymentRequest $request): bool => $request->returnUrl === 'https://shop.example.com/checkout/done?step=2&payment='.$payment->public_id);

    foreach (['http://shop.example.com/done', 'https://evil.example.net/done', 'https://user:pw@shop.example.com/done', 'https://shop.example.com/done#x', 'javascript:alert(1)'] as $url) {
        createPayment($this->payer, Payments::body(['INV-2'], ['return_url' => $url]))
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('return_url', 'errors');
    }
});

it('needs an Idempotency-Key and a signed-in caller', function (): void {
    $this->postJson('/box-office/payments', Payments::body(), ['Idempotency-Key' => 'k-1'])->assertUnauthorized();

    $this->actingAs($this->payer)->postJson('/box-office/payments', Payments::body())
        ->assertStatus(400)
        ->assertJsonPath('type', 'urn:box-office:problem:idempotency_key_missing');

    $this->gateway->assertNothingSent();
});

it('replays a repeated request, and never charges twice once its key has expired', function (): void {
    $first = createPayment($this->payer, Payments::body(), 'key-1')->assertCreated();

    createPayment($this->payer, Payments::body(), 'key-1')
        ->assertCreated()
        ->assertJsonPath('data.id', $first->json('data.id'));

    // The stored response is gone; the request key still finds the payment.
    IdempotencyKeyModel::query()->delete();

    createPayment($this->payer, Payments::body(), 'key-1')
        ->assertCreated()
        ->assertJsonPath('data.id', $first->json('data.id'));

    $this->gateway->assertAuthorizedTimes(1);
    expect(PaymentModel::query()->count())->toBe(1);
});

it('records a declined answer for the replay too', function (): void {
    $this->gateway->authorizeReturns(GatewayResult::refused('refused'));

    createPayment($this->payer, Payments::body(), 'key-2')->assertStatus(402);
    createPayment($this->payer, Payments::body(), 'key-2')->assertStatus(402)->assertJsonPath('payment.status', 'failed');

    $this->gateway->assertAuthorizedTimes(1);
});

it('limits how often one caller starts a payment', function (): void {
    config()->set('box-office.limits.payments_per_minute', 1);
    $this->gateway->authorizeReturns(GatewayResult::pending(), GatewayResult::pending());

    createPayment($this->payer, Payments::body(['INV-1']))->assertCreated();

    createPayment($this->payer, Payments::body(['INV-2']))
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertJsonPath('type', 'urn:box-office:problem:rate_limited');

    // Another caller has a limit of their own.
    createPayment(user(), Payments::body(['INV-2']))->assertCreated();
});

it('makes the payer\'s gateway customer once', function (): void {
    $this->gateway->authorizeReturns(GatewayResult::pending(), GatewayResult::pending());

    createPayment($this->payer, Payments::body(['INV-1']))->assertCreated();
    createPayment($this->payer, Payments::body(['INV-2']))->assertCreated();

    $payments = PaymentModel::query()->get();

    expect($payments->pluck('customer_id')->unique()->all())->toHaveCount(1);
});

it('sends the merchant reference the payable chose, and never reuses one', function (): void {
    $this->gateway->authorizeReturns(GatewayResult::pending(), GatewayResult::pending());
    InvoicePayable::$merchantReference = 'ORDER-1001';

    createPayment($this->payer, Payments::body(['INV-1']))
        ->assertCreated()
        ->assertJsonPath('data.merchant_reference', 'ORDER-1001');

    $this->gateway->assertAuthorized(fn (PaymentRequest $request): bool => $request->merchantReference === 'ORDER-1001');

    createPayment($this->payer, Payments::body(['INV-2']))
        ->assertUnprocessable()
        ->assertJsonPath('errors.payable.0', 'This has already been paid for under the same reference.');

    expect(PaymentModel::query()->sole()->merchant_reference)->toBe('ORDER-1001');
});

it('takes a merchant reference of 1 to 64 characters', function (): void {
    $prepare = fn (string $reference): PreparedPayable => new PreparedPayable(
        [new PayableLine('INV-1', Money::of(100, 'USD'), 'Invoice INV-1')],
        Money::of(100, 'USD'),
        'Invoices',
        merchantReference: $reference,
    );

    expect($prepare(str_repeat('r', 64))->merchantReference)->toBe(str_repeat('r', 64))
        ->and(fn (): PreparedPayable => $prepare(str_repeat('r', 65)))->toThrow(InvalidArgumentException::class, 'A merchant reference must be 1 to 64 characters.')
        ->and(fn (): PreparedPayable => $prepare(''))->toThrow(InvalidArgumentException::class, 'A merchant reference must be 1 to 64 characters.');
});

it('charges the payer and sends the address on file that the configured resolvers give', function (): void {
    $household = user();
    HouseholdPayerResolver::$household = $household;
    config()->set('box-office.resolvers.payer', HouseholdPayerResolver::class);
    config()->set('box-office.resolvers.billing_address', OnFileBillingAddress::class);
    app()->forgetScopedInstances();

    createPayment($this->payer, Payments::body())->assertCreated();

    $payment = PaymentModel::query()->sole();

    expect($payment->payer_id)->toBe((string) $household->getKey())
        ->and($payment->payer_id)->not->toBe((string) $this->payer->getKey());

    $this->gateway->assertAuthorized(fn (PaymentRequest $request): bool => $request->billingAddress?->postalCode === '12345'
        && $request->billingAddress->city === 'Springfield');
});
