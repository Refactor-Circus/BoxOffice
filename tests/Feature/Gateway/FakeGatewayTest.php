<?php

declare(strict_types=1);

use PHPUnit\Framework\AssertionFailedError;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\ConfirmRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\OperationResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\PaymentRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeGateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\GatewayOutcome;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\OperationStatus;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\SetupFutureUsage;
use RefactorCircus\BoxOffice\Facades\BoxOffice;
use RefactorCircus\BoxOffice\Support\Currency;
use RefactorCircus\BoxOffice\Support\Money;

function fakePayment(string $reference = 'pay_01', SetupFutureUsage $future = SetupFutureUsage::None, ?string $token = null): PaymentRequest
{
    return new PaymentRequest($reference, Money::of(1000, 'USD'), $token === null ? ['type' => 'card', 'brand' => 'mastercard', 'last_four' => '5454'] : null, $token, 'cus_01', setupFutureUsage: $future);
}

it('authorises by default with a fake card, storing a token only when asked to', function (): void {
    $gateway = BoxOffice::fake();

    $once = $gateway->authorize(fakePayment(), 'pay_01');
    $stored = $gateway->authorize(fakePayment('pay_02', SetupFutureUsage::OffSession), 'pay_02');
    $reused = $gateway->authorize(fakePayment('pay_03', token: 'tok_saved'), 'pay_03');

    expect($once->outcome)->toBe(GatewayOutcome::Authorised)
        ->and($once->merchantReference)->toBe('pay_01')
        ->and($once->token)->toBeNull()
        ->and($once->method?->brand)->toBe('mastercard')
        ->and($once->method?->lastFour)->toBe('5454')
        ->and($stored->token)->toStartWith('fake_tok_')
        ->and($stored->networkTransactionReference)->not->toBeNull()
        ->and($reused->token)->toBe('tok_saved');
});

it('reports the same fingerprint for the same card payload', function (): void {
    $gateway = BoxOffice::fake();

    expect($gateway->authorize(fakePayment('pay_01'), 'a')->method?->fingerprint)
        ->toBe($gateway->authorize(fakePayment('pay_02'), 'b')->method?->fingerprint);
});

it('answers scripted results in order, then the default', function (): void {
    $gateway = BoxOffice::fake()->authorizeReturns(
        GatewayResult::unknown('timeout'),
        fn (PaymentRequest $request, string $key): GatewayResult => GatewayResult::refused($request->merchantReference.':'.$key),
    );

    expect($gateway->authorize(fakePayment(), 'k1')->outcome)->toBe(GatewayOutcome::Unknown)
        ->and($gateway->authorize(fakePayment(), 'k2')->failureCode)->toBe('pay_01:k2')
        ->and($gateway->authorize(fakePayment(), 'k3')->outcome)->toBe(GatewayOutcome::Authorised);
});

it('records requests with their idempotency keys', function (): void {
    $gateway = BoxOffice::fake();
    $gateway->authorize(fakePayment(), 'pay_01');

    expect($gateway->sent(FakeGateway::AUTHORIZE))->toHaveCount(1)
        ->and($gateway->sent()[0]['idempotencyKey'])->toBe('pay_01');

    $gateway->assertAuthorized(fn (PaymentRequest $request, string $key): bool => $request->amount->minor === 1000 && $key === 'pay_01');
    $gateway->assertAuthorizedTimes(1);
});

it('does not record a call that was never sent', function (): void {
    $gateway = BoxOffice::fake()->authorizeReturns(GatewayUnavailableException::notSent('fake'), GatewayResult::notSent('connection_refused'));

    expect(fn () => $gateway->authorize(fakePayment(), 'k1'))->toThrow(GatewayUnavailableException::class)
        ->and($gateway->authorize(fakePayment(), 'k2')->outcome)->toBe(GatewayOutcome::NotSent);

    $gateway->assertNothingSent();
});

it('records a call that failed after sending, then throws', function (): void {
    $gateway = BoxOffice::fake()->captureReturns(new RuntimeException('read timeout'));

    expect(fn () => $gateway->capture('psp', Money::of(100, 'USD'), true, 'cap_01'))->toThrow(RuntimeException::class, 'read timeout');

    $gateway->assertCaptured();
});

it('captures, cancels, refunds and disables tokens, with assertions', function (): void {
    $gateway = BoxOffice::fake()->refundReturns(OperationResult::pending('ref_psp'));

    expect($gateway->capture('psp_1', Money::of(400, 'USD'), false, 'cap_01')->status)->toBe(OperationStatus::Succeeded)
        ->and($gateway->refund('psp_1', Money::of(100, 'USD'), 'duplicate', 're_01')->reference)->toBe('ref_psp')
        ->and($gateway->cancel('psp_2', 'pay_02:cancel')->status)->toBe(OperationStatus::Succeeded);

    $gateway->disableToken('tok_1', 'cus_01');

    $gateway->assertCaptured(fn (string $reference, Money $amount, bool $final, string $key): bool => $reference === 'psp_1' && $amount->minor === 400 && ! $final && $key === 'cap_01');
    $gateway->assertRefunded(fn (string $reference, Money $amount, ?string $reason): bool => $reason === 'duplicate');
    $gateway->assertCancelled(fn (string $reference, string $key): bool => $key === 'pay_02:cancel');
    $gateway->assertTokenDisabled(fn (string $token, string $customer): bool => $token === 'tok_1' && $customer === 'cus_01');
});

it('fails its assertions when nothing matches', function (): void {
    $gateway = BoxOffice::fake();

    expect(fn () => $gateway->assertAuthorized())->toThrow(AssertionFailedError::class)
        ->and(fn () => $gateway->assertCaptured())->toThrow(AssertionFailedError::class)
        ->and(fn () => $gateway->assertRefunded())->toThrow(AssertionFailedError::class)
        ->and(fn () => $gateway->assertCancelled())->toThrow(AssertionFailedError::class)
        ->and(fn () => $gateway->assertTokenDisabled())->toThrow(AssertionFailedError::class);

    $gateway->authorize(fakePayment(), 'k');

    expect(fn () => $gateway->assertAuthorized(fn (): bool => false))->toThrow(AssertionFailedError::class)
        ->and(fn () => $gateway->assertNothingSent())->toThrow(AssertionFailedError::class);
});

it('confirms with what it authorised and looks payments up', function (): void {
    $gateway = BoxOffice::fake();
    $first = $gateway->authorize(fakePayment(), 'pay_01');

    $confirmed = $gateway->confirm(new ConfirmRequest('pay_01', ['details' => []]), 'pay_01:confirm:x');

    expect($confirmed->reference)->toBe($first->reference)
        ->and($gateway->retrieve('', 'pay_01')?->reference)->toBe($first->reference)
        ->and($gateway->retrieve('', 'pay_unknown'))->toBeNull();

    $gateway->retrieveReturns(GatewayResult::pending('psp'));

    expect($gateway->retrieve('', 'pay_01')?->outcome)->toBe(GatewayOutcome::Pending);
});

it('creates sessions and customers', function (): void {
    $gateway = BoxOffice::fake();

    expect($gateway->createSession(fakePayment(), 'pay_01')->clientPayload)->toHaveKeys(['id', 'client_secret'])
        ->and($gateway->createCustomer('cus_01', 'cus_01'))->toBe('fake_cus_cus_01');

    $gateway->assertSessionCreated();
});

it('can count a currency\'s minor units differently', function (): void {
    $gateway = BoxOffice::fake()->withMinorUnits('isk', 2);

    expect($gateway->minorUnits(Currency::of('ISK')))->toBe(2)
        ->and($gateway->minorUnits(Currency::of('USD')))->toBeNull();
});

it('refuses a scripted answer of the wrong type', function (): void {
    $gateway = BoxOffice::fake()->captureReturns(fn (): string => 'nope');

    expect(fn () => $gateway->capture('psp', Money::of(1, 'USD'), true, 'k'))->toThrow(LogicException::class);
});
