<?php

declare(strict_types=1);

use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenRefusalMessages;

function adyenRefusalMessages(): AdyenRefusalMessages
{
    $loader = new ArrayLoader;
    $loader->addMessages('en', 'adyen', require __DIR__.'/../../../lang/en/adyen.php', 'box-office');

    return new AdyenRefusalMessages(new Translator($loader, 'en'));
}

it('gives shopper-actionable codes their own message', function (string $code, string $key): void {
    $messages = require __DIR__.'/../../../lang/en/adyen.php';

    expect(AdyenRefusalMessages::keyFor($code))->toBe($key)
        ->and(adyenRefusalMessages()->message($code))->toBe($messages['refusals'][$key]);
})->with([
    ['6', 'expired_card'],
    ['12', 'insufficient_funds'],
    ['24', 'cvc_declined'],
    ['11', 'authentication_failed'],
    ['9', 'issuer_unavailable'],
]);

it('falls back to the generic message for fraud, risk, ambiguous and unknown codes', function (?string $code): void {
    $messages = require __DIR__.'/../../../lang/en/adyen.php';

    expect(adyenRefusalMessages()->message($code))->toBe($messages['refusals']['generic']);
})->with(['2', '3', '5', '14', '20', '22', '27', '31', '44', '999', 'abc', null]);

it('has a message for every key it maps to', function (): void {
    $messages = require __DIR__.'/../../../lang/en/adyen.php';

    expect(array_diff(array_unique(AdyenRefusalMessages::CODES), array_keys($messages['refusals'])))->toBe([]);
});
