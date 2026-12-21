<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenSignature;
use RefactorCircus\BoxOffice\Tests\Fixtures\Adyen\AdyenFixtures;

/**
 * Adyen's published example ("Verify HMAC signatures").
 *
 * @return array<string, mixed>
 */
function adyenPublishedItem(): array
{
    return [
        'pspReference' => '7914073381342284',
        'originalReference' => '',
        'merchantAccountCode' => 'TestMerchant',
        'merchantReference' => 'TestPayment-1407325143704',
        'amount' => ['value' => 1130, 'currency' => 'EUR'],
        'eventCode' => 'AUTHORISATION',
        'success' => 'true',
        'additionalData' => ['hmacSignature' => 'coqCmt/IZ4E3CzPvMY8zTjQVL5hYJUiBRg8UU+iCWo0='],
    ];
}

it('builds the signing string from the eight fields, empty ones as empty strings', function (): void {
    expect(AdyenSignature::signingString(adyenPublishedItem()))
        ->toBe('7914073381342284::TestMerchant:TestPayment-1407325143704:1130:EUR:AUTHORISATION:true');
});

it('reproduces Adyen\'s published signature', function (): void {
    expect(AdyenSignature::sign(AdyenSignature::signingString(adyenPublishedItem()), AdyenFixtures::HMAC_KEY))
        ->toBe('coqCmt/IZ4E3CzPvMY8zTjQVL5hYJUiBRg8UU+iCWo0=');
});

it('verifies an item with the current or the previous key', function (): void {
    expect(AdyenSignature::verifyItem(adyenPublishedItem(), [AdyenFixtures::HMAC_KEY]))->toBeTrue()
        ->and(AdyenSignature::verifyItem(adyenPublishedItem(), [AdyenFixtures::OTHER_KEY, AdyenFixtures::HMAC_KEY]))->toBeTrue()
        ->and(AdyenSignature::verifyItem(adyenPublishedItem(), [AdyenFixtures::OTHER_KEY]))->toBeFalse();
});

it('refuses an item whose signed fields were changed', function (): void {
    $item = adyenPublishedItem();
    $item['amount']['value'] = 1;

    expect(AdyenSignature::verifyItem($item, [AdyenFixtures::HMAC_KEY]))->toBeFalse();
});

it('refuses an item without a signature', function (): void {
    $item = adyenPublishedItem();
    unset($item['additionalData']);

    expect(AdyenSignature::verifyItem($item, [AdyenFixtures::HMAC_KEY]))->toBeFalse();
});

it('ignores a key that is not hex', function (): void {
    expect(AdyenSignature::sign('payload', 'not-a-hex-key'))->toBeNull()
        ->and(AdyenSignature::verifyItem(adyenPublishedItem(), ['not-a-hex-key']))->toBeFalse();
});

it('verifies a header signature over the raw body', function (): void {
    $body = AdyenFixtures::raw('token-created');
    $signature = base64_encode(hash_hmac('sha256', $body, (string) hex2bin(AdyenFixtures::HMAC_KEY), true));

    expect(AdyenSignature::verifyBody($body, $signature, [AdyenFixtures::HMAC_KEY]))->toBeTrue()
        ->and(AdyenSignature::verifyBody($body.' ', $signature, [AdyenFixtures::HMAC_KEY]))->toBeFalse()
        ->and(AdyenSignature::verifyBody($body, null, [AdyenFixtures::HMAC_KEY]))->toBeFalse();
});
