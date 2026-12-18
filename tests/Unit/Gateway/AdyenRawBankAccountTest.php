<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Domains\Gateway\Data\SetupRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenOptions;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenPayloads;
use RefactorCircus\BoxOffice\Support\Currency;

it('sends a raw-entry bank account as Adyen ACH fields', function (): void {
    $body = AdyenPayloads::setup(new SetupRequest('seti_01', 'cus_01', Currency::of('USD'), [
        'type' => 'bank_account',
        'account_number' => '123456789',
        'routing_number' => '011000138',
        'account_type' => 'savings',
        'holder_name' => 'A. Payer',
        'country' => 'US',
    ]), new AdyenOptions(apiKey: 'key', merchantAccount: 'TestMerchant'));

    expect($body['paymentMethod'])->toBe([
        'type' => 'ach',
        'bankAccountNumber' => '123456789',
        'bankLocationId' => '011000138',
        'bankAccountType' => 'savings',
        'ownerName' => 'A. Payer',
    ]);
});

it('passes a client SDK payload through as it came', function (): void {
    $payload = ['type' => 'ach', 'encryptedBankAccountNumber' => 'adyenjs_x', 'encryptedBankLocationId' => 'adyenjs_y'];

    expect(AdyenPayloads::paymentMethod($payload))->toBe($payload);
});
