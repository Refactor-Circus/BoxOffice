<?php

declare(strict_types=1);

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CreatesCustomers;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RefusalMessages;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RetrievesPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\ConfirmRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\PaymentRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\SetupRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenGateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenOptions;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\GatewayOutcome;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\OperationStatus;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Support\Currency;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Tests\Fixtures\Adyen\AdyenFixtures;

const ADYEN_TEST_URL = 'https://checkout-test.adyen.com/v71';

beforeEach(function (): void {
    Sleep::fake();

    config()->set('box-office.gateways.adyen', [
        ...(array) config('box-office.gateways.adyen'),
        'api_key' => 'test_api_key',
        'merchant_account' => AdyenFixtures::MERCHANT,
    ]);
});

function adyen(): AdyenGateway
{
    $gateway = app(GatewayManager::class)->gateway('adyen');

    return $gateway instanceof AdyenGateway ? $gateway : throw new LogicException('Not Adyen.');
}

/**
 * The Adyen gateway as the manager builds it when the app runs in
 * production (switching the test app's environment would make its
 * migration rollback ask for confirmation).
 */
function adyenInProduction(): AdyenGateway
{
    /** @var array<string, mixed> $config */
    $config = config('box-office.gateways.adyen');

    return new AdyenGateway('adyen', AdyenOptions::fromConfig($config, true, 2), app(HttpFactory::class), app(RefusalMessages::class));
}

function adyenPayment(?string $email = null): PaymentRequest
{
    return new PaymentRequest('pay_01', Money::of(1000, 'USD'), ['type' => 'scheme', 'encryptedCardNumber' => 'adyenjs_x'], email: $email);
}

it('posts payments to the test endpoint with the API key and idempotency key', function (): void {
    Http::fake([ADYEN_TEST_URL.'/payments' => Http::response(AdyenFixtures::json('payments-authorised'))]);

    $result = adyen()->authorize(adyenPayment(), 'pay_01');

    expect($result->outcome)->toBe(GatewayOutcome::Authorised);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === ADYEN_TEST_URL.'/payments'
        && $request->header('Idempotency-Key') === ['pay_01']
        && $request->header('x-API-key') === ['test_api_key']
        && $request['merchantAccount'] === AdyenFixtures::MERCHANT
        && $request['reference'] === 'pay_01'
        && $request['amount'] === ['value' => 1000, 'currency' => 'USD']);
});

it('sends the shopper email only with send_shopper_email on', function (bool $send): void {
    config()->set('box-office.gateways.adyen.send_shopper_email', $send);
    Http::fake(['*' => Http::response(AdyenFixtures::json('payments-authorised'))]);

    adyen()->authorize(adyenPayment('payer@example.com'), 'pay_01');

    Http::assertSent(fn (Request $request): bool => isset($request['shopperEmail']) === $send);
})->with([true, false]);

it('retries a transient answer with the same idempotency key, backing off', function (): void {
    Http::fake(['*' => Http::sequence()
        ->push(AdyenFixtures::json('error-409-transient'), 409, ['transient-error' => 'true'])
        ->push(AdyenFixtures::json('error-500'), 500, ['transient-error' => 'true'])
        ->push(AdyenFixtures::json('payments-authorised'))]);

    expect(adyen()->authorize(adyenPayment(), 'pay_01')->outcome)->toBe(GatewayOutcome::Authorised);

    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request): bool => $request->header('Idempotency-Key') === ['pay_01']);
    Http::assertNotSent(fn (Request $request): bool => $request->header('Idempotency-Key') !== ['pay_01']);
    Sleep::assertSequence([Sleep::for(200)->milliseconds(), Sleep::for(400)->milliseconds()]);
});

it('gives up after box-office.gateway_retries and answers unknown', function (): void {
    config()->set('box-office.gateway_retries', 1);
    Http::fake(['*' => Http::response(AdyenFixtures::json('error-500'), 500, ['transient-error' => 'true'])]);

    $result = adyen()->authorize(adyenPayment(), 'pay_01');

    expect($result->outcome)->toBe(GatewayOutcome::Unknown)
        ->and($result->transient)->toBeTrue();

    Http::assertSentCount(2);
});

it('never retries an answer that is not transient', function (): void {
    Http::fake(['*' => Http::response(AdyenFixtures::json('error-500'), 500)]);

    expect(adyen()->authorize(adyenPayment(), 'pay_01')->outcome)->toBe(GatewayOutcome::Unknown);

    Http::assertSentCount(1);
    Sleep::assertNeverSlept();
});

it('answers not_sent when the connection was never made', function (): void {
    Http::fake(['*' => Http::failedConnection()]);

    expect(adyen()->authorize(adyenPayment(), 'pay_01')->outcome)->toBe(GatewayOutcome::NotSent);
});

it('answers unknown when the connection failed after sending', function (): void {
    Http::fake(['*' => Http::failedConnection('cURL error 28: Operation timed out after 30001 milliseconds with 0 bytes received')]);

    expect(adyen()->authorize(adyenPayment(), 'pay_01')->outcome)->toBe(GatewayOutcome::Unknown);
});

it('times out after the shipped 5 s to connect and 30 s in all, and follows no redirect', function (): void {
    /** @var list<array<string, mixed>> $options */
    $options = [];

    Http::fake(function (Request $request, array $sent) use (&$options) {
        $options[] = $sent;

        return Http::response('', 302, ['Location' => 'https://elsewhere.example/payments']);
    });

    $result = adyen()->authorize(adyenPayment(), 'pay_01');

    expect(config('box-office.gateways.adyen.timeout'))->toBe(['connect' => 5, 'request' => 30])
        ->and($options)->toHaveCount(1)
        ->and($options[0]['connect_timeout'] ?? null)->toBe(5)
        ->and($options[0]['timeout'] ?? null)->toBe(30)
        ->and($options[0]['allow_redirects'] ?? null)->toBeFalse()
        ->and($result->outcome)->not->toBe(GatewayOutcome::Authorised);

    Http::assertSentCount(1);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'elsewhere.example'));
});

it('never logs what it sends or what Adyen answers', function (): void {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $message) use (&$logged): void {
        $logged[] = $message->message;
    });

    Http::fake(['*' => Http::sequence()
        ->push(AdyenFixtures::json('payments-authorised'))
        ->push(AdyenFixtures::json('payments-refused'))
        ->push(AdyenFixtures::json('error-422-validation'), 422)
        ->push(AdyenFixtures::json('error-500'), 500)
        ->push(AdyenFixtures::json('error-500'), 500)]);

    foreach (['authorised', 'refused', 'invalid', 'failed'] as $answer) {
        adyen()->authorize(adyenPayment('payer@example.com'), 'pay_'.$answer);
    }

    adyen()->refund('PSP', Money::of(1, 'USD'), null, 're_01');

    expect($logged)->toBe([]);
});

it('calls live only in production with a valid prefix', function (): void {
    config()->set('box-office.gateways.adyen.environment', 'live');
    config()->set('box-office.gateways.adyen.live_url_prefix', 'abc-company');
    Http::fake(['*' => Http::response(AdyenFixtures::json('payments-authorised'))]);

    $gateway = adyenInProduction();

    expect($gateway->scope()->environment)->toBe('live');

    $gateway->authorize(adyenPayment(), 'pay_01');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://abc-company-checkout-live.adyenpayments.com/checkout/v71/payments');
});

it('refuses a live call without a valid prefix before sending anything', function (): void {
    config()->set('box-office.gateways.adyen.environment', 'live');
    config()->set('box-office.gateways.adyen.live_url_prefix', 'evil.example.com/');
    Http::fake();

    expect(fn () => adyenInProduction()->authorize(adyenPayment(), 'pay_01'))->toThrow(GatewayUnavailableException::class);

    Http::assertNothingSent();
});

it('stays on test outside production even when configured live', function (): void {
    config()->set('box-office.gateways.adyen.environment', 'live');
    config()->set('box-office.gateways.adyen.live_url_prefix', 'abc');
    Http::fake(['*' => Http::response(AdyenFixtures::json('payments-authorised'))]);

    adyen()->authorize(adyenPayment(), 'pay_01');

    expect(adyen()->scope()->environment)->toBe('test');
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), ADYEN_TEST_URL));
});

it('uses an explicit url', function (): void {
    config()->set('box-office.gateways.adyen.url', 'https://adyen.proxy.internal/v71/');
    Http::fake(['*' => Http::response(AdyenFixtures::json('payments-authorised'))]);

    adyen()->authorize(adyenPayment(), 'pay_01');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://adyen.proxy.internal/v71/payments');
});

it('captures, cancels and refunds by the payment reference, answering pending', function (): void {
    Http::fake(['*' => Http::response(AdyenFixtures::json('modification-received'), 201)]);

    $capture = adyen()->capture('QFQTPCQ8HXSKGK82', Money::of(400, 'USD'), false, 'cap_01');
    $cancel = adyen()->cancel('QFQTPCQ8HXSKGK82', 'pay_01:cancel');
    $refund = adyen()->refund('QFQTPCQ8HXSKGK82', Money::of(250, 'USD'), 'fraudulent', 're_01');

    expect([$capture->status, $cancel->status, $refund->status])->toBe([OperationStatus::Pending, OperationStatus::Pending, OperationStatus::Pending])
        ->and($capture->reference)->toBe('JDD6LKT8MBLZNN84');

    Http::assertSent(fn (Request $request): bool => $request->url() === ADYEN_TEST_URL.'/payments/QFQTPCQ8HXSKGK82/captures'
        && $request->header('Idempotency-Key') === ['cap_01']
        && $request['amount'] === ['value' => 400, 'currency' => 'USD']
        && $request['reference'] === 'cap_01');
    Http::assertSent(fn (Request $request): bool => $request->url() === ADYEN_TEST_URL.'/payments/QFQTPCQ8HXSKGK82/cancels'
        && $request->header('Idempotency-Key') === ['pay_01:cancel']);
    Http::assertSent(fn (Request $request): bool => $request->url() === ADYEN_TEST_URL.'/payments/QFQTPCQ8HXSKGK82/refunds'
        && $request['merchantRefundReason'] === 'FRAUD'
        && $request['amount'] === ['value' => 250, 'currency' => 'USD']);
});

it('throws gateway_unavailable when an operation could not be sent', function (): void {
    Http::fake(['*' => Http::failedConnection()]);

    expect(fn () => adyen()->capture('PSP', Money::of(1, 'USD'), true, 'cap_01'))->toThrow(GatewayUnavailableException::class);
});

it('answers unknown for an operation that failed with a 5xx', function (): void {
    Http::fake(['*' => Http::response(AdyenFixtures::json('error-500'), 500)]);

    expect(adyen()->refund('PSP', Money::of(1, 'USD'), null, 're_01')->status)->toBe(OperationStatus::Unknown);
});

it('continues a payment through /payments/details', function (): void {
    Http::fake(['*' => Http::response(AdyenFixtures::json('payments-details-authorised'))]);

    $result = adyen()->confirm(new ConfirmRequest('pay_01', ['details' => ['threeDSResult' => 'eyJ0'], 'evil' => 'x']), 'pay_01:confirm:abc');

    expect($result->outcome)->toBe(GatewayOutcome::Authorised);
    Http::assertSent(fn (Request $request): bool => $request->url() === ADYEN_TEST_URL.'/payments/details'
        && $request->data() === ['details' => ['threeDSResult' => 'eyJ0']]);
});

it('sets up a method with a zero-amount payment', function (): void {
    Http::fake(['*' => Http::response(AdyenFixtures::json('payments-stored-authorised'))]);

    $result = adyen()->setup(new SetupRequest('seti_01', 'cus_01', Currency::of('USD'), ['type' => 'scheme']), 'seti_01');

    expect($result->token)->toBe('M5N7TQ4TG5PFWR50');
    Http::assertSent(fn (Request $request): bool => $request['amount'] === ['value' => 0, 'currency' => 'USD'] && $request['storePaymentMethod'] === true);
});

it('creates a client session', function (): void {
    Http::fake(['*' => Http::response(AdyenFixtures::json('sessions-created'), 201)]);

    $session = adyen()->createSession(new PaymentRequest('pay_01', Money::of(1000, 'USD'), returnUrl: 'https://shop.example/return'), 'pay_01');

    expect($session->reference)->toBe('CSD9CAC34EBAE225DD')
        ->and($session->clientPayload)->toBe(['id' => 'CSD9CAC34EBAE225DD', 'sessionData' => 'Ab02b4c0!BQABAgBfYI29...'])
        ->and($session->expiresAt?->format(DATE_ATOM))->toBe('2026-12-18T15:38:59+01:00');
    Http::assertSent(fn (Request $request): bool => $request->url() === ADYEN_TEST_URL.'/sessions');
});

it('disables a token with DELETE, treating a missing token as disabled', function (): void {
    Http::fake(['*' => Http::sequence()->push(null, 204)->push(null, 404)->push(AdyenFixtures::json('error-500'), 500)]);

    adyen()->disableToken('M5N7TQ4TG5PFWR50', 'cus_01');
    adyen()->disableToken('M5N7TQ4TG5PFWR50', 'cus_01');

    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE'
        && $request->url() === ADYEN_TEST_URL.'/storedPaymentMethods/M5N7TQ4TG5PFWR50?shopperReference=cus_01&merchantAccount='.AdyenFixtures::MERCHANT);

    expect(fn () => adyen()->disableToken('M5N7TQ4TG5PFWR50', 'cus_01'))->toThrow(GatewayUnavailableException::class);
});

it('offers no payment lookup and no customer objects', function (): void {
    expect(adyen())->not->toBeInstanceOf(RetrievesPayments::class)
        ->and(adyen())->not->toBeInstanceOf(CreatesCustomers::class)
        ->and(adyen()->minorUnits(Currency::of('JPY')))->toBeNull()
        ->and(adyen()->scope()->toArray())->toBe(['gateway' => 'adyen', 'merchant_account' => AdyenFixtures::MERCHANT, 'environment' => 'test']);
});

it('reads its webhooks with the configured keys', function (): void {
    config()->set('box-office.gateways.adyen.webhook_hmac_key', AdyenFixtures::HMAC_KEY);

    expect(adyen()->notifications()->parse(AdyenFixtures::request(AdyenFixtures::notification())))->toHaveCount(1);
});
