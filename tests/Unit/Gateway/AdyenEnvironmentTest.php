<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenEnvironment;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenOptions;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;

it('calls the test endpoint by default', function (): void {
    expect(AdyenEnvironment::baseUrl(null, 'test', null, true))->toBe('https://checkout-test.adyen.com/v71');
});

it('calls live only when the environment is live and the app runs in production', function (): void {
    expect(AdyenEnvironment::baseUrl(null, 'live', 'abc-Company', true))->toBe('https://abc-Company-checkout-live.adyenpayments.com/checkout/v71')
        ->and(AdyenEnvironment::baseUrl(null, 'live', 'abc-Company', false))->toBe('https://checkout-test.adyen.com/v71')
        ->and(AdyenEnvironment::isLive('live', false))->toBeFalse()
        ->and(AdyenEnvironment::isLive('test', true))->toBeFalse();
});

it('refuses a live prefix that is missing or not letters, digits and dashes', function (?string $prefix): void {
    AdyenEnvironment::baseUrl(null, 'live', $prefix, true);
})->with([null, 'evil.example.com/x', 'abc_def', ''])->throws(GatewayUnavailableException::class);

it('lets an explicit url win', function (): void {
    expect(AdyenEnvironment::baseUrl('https://adyen.internal/checkout/v71/', 'live', null, true))->toBe('https://adyen.internal/checkout/v71');
});

it('reports the environment calls actually go to', function (): void {
    expect((new AdyenOptions(environment: 'live', liveUrlPrefix: 'abc', appInProduction: false))->effectiveEnvironment())->toBe('test')
        ->and((new AdyenOptions(environment: 'live', liveUrlPrefix: 'abc', appInProduction: true))->effectiveEnvironment())->toBe('live');
});

it('reads its options from config', function (): void {
    $options = AdyenOptions::fromConfig([
        'api_key' => ' key ',
        'merchant_account' => 'TestMerchant',
        'environment' => 'LIVE',
        'webhook_hmac_key' => 'AA',
        'webhook_previous_hmac_key' => '',
        'token_webhook_hmac_key' => 'BB',
        'token_webhook_previous_hmac_key' => 'CC',
        'send_shopper_email' => true,
        'timeout' => ['connect' => 3, 'request' => 20],
    ], true, 4);

    expect($options->apiKey)->toBe('key')
        ->and($options->environment)->toBe('live')
        ->and($options->webhookKeys())->toBe(['AA'])
        ->and($options->tokenWebhookKeys())->toBe(['BB', 'CC'])
        ->and($options->sendShopperEmail)->toBeTrue()
        ->and($options->connectTimeout)->toBe(3)
        ->and($options->requestTimeout)->toBe(20)
        ->and($options->retries)->toBe(4);
});
