<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RefusalMessages;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenResults;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\GatewayOutcome;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\NextActionType;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\OperationStatus;
use RefactorCircus\BoxOffice\Tests\Fixtures\Adyen\AdyenFixtures;

function adyenResults(): AdyenResults
{
    return new AdyenResults(new class implements RefusalMessages
    {
        public function message(?string $code): string
        {
            return 'message for '.($code ?? 'none');
        }
    });
}

it('maps result codes to outcomes', function (string $resultCode, GatewayOutcome $outcome): void {
    expect(adyenResults()->payment(200, ['resultCode' => $resultCode, 'pspReference' => 'PSP'])->outcome)->toBe($outcome);
})->with([
    ['Authorised', GatewayOutcome::Authorised],
    ['Pending', GatewayOutcome::Pending],
    ['Received', GatewayOutcome::Pending],
    ['RedirectShopper', GatewayOutcome::ActionRequired],
    ['IdentifyShopper', GatewayOutcome::ActionRequired],
    ['ChallengeShopper', GatewayOutcome::ActionRequired],
    ['PresentToShopper', GatewayOutcome::ActionRequired],
    ['Refused', GatewayOutcome::Refused],
    ['Cancelled', GatewayOutcome::Refused],
    ['Error', GatewayOutcome::Refused],
    ['SomethingNew', GatewayOutcome::Unknown],
]);

it('maps HTTP statuses to outcomes', function (int $status, string $fixture, GatewayOutcome $outcome): void {
    expect(adyenResults()->payment($status, AdyenFixtures::json($fixture))->outcome)->toBe($outcome);
})->with([
    'server error' => [500, 'error-500', GatewayOutcome::Unknown],
    'bad gateway' => [502, 'error-500', GatewayOutcome::Unknown],
    'timeout' => [408, 'error-500', GatewayOutcome::Unknown],
    'conflict' => [409, 'error-409-transient', GatewayOutcome::Unknown],
    'already processed' => [422, 'error-422-704', GatewayOutcome::Unknown],
    'validation' => [422, 'error-422-validation', GatewayOutcome::Refused],
    'unauthorised' => [401, 'error-422-validation', GatewayOutcome::Refused],
    'rate limited' => [429, 'error-422-validation', GatewayOutcome::NotSent],
    'redirect' => [302, 'error-500', GatewayOutcome::Unknown],
]);

it('reads an authorised payment: references, token, network reference and an allow-listed card summary', function (): void {
    $result = adyenResults()->payment(200, AdyenFixtures::json('payments-authorised'));

    expect($result->reference)->toBe('QFQTPCQ8HXSKGK82')
        ->and($result->merchantReference)->toBe('pay_01conformance')
        ->and($result->token)->toBe('M5N7TQ4TG5PFWR50')
        ->and($result->networkTransactionReference)->toBe('583467001101296')
        ->and($result->method?->toArray())->toBe([
            'type' => 'card',
            'brand' => 'visa',
            'last_four' => '1111',
            'expiry_month' => 3,
            'expiry_year' => 2030,
            'funding' => 'credit',
            'fingerprint' => 'V0010013018036776997406844475',
            'network_token' => false,
            'issuer_country' => 'NL',
            'bank_name' => null,
            'account_type' => null,
        ])
        ->and(serialize($result))->not->toContain('411111')
        ->and(serialize($result))->not->toContain('J. Smith');
});

it('reads the token from tokenization when present', function (): void {
    expect(adyenResults()->payment(200, AdyenFixtures::json('payments-stored-authorised'))->token)->toBe('M5N7TQ4TG5PFWR50');
});

it('gives a refusal its reason code and a shopper-safe message', function (): void {
    $result = adyenResults()->payment(200, AdyenFixtures::json('payments-refused'));

    expect($result->outcome)->toBe(GatewayOutcome::Refused)
        ->and($result->failureCode)->toBe('6')
        ->and($result->failureMessage)->toBe('message for 6');
});

it('gives a 4xx a generic message and the error code', function (): void {
    $result = adyenResults()->payment(422, AdyenFixtures::json('error-422-validation'));

    expect($result->failureCode)->toBe('14_030')
        ->and($result->failureMessage)->toBe('message for none')
        ->and($result->httpStatus)->toBe(422);
});

it('maps actions to next actions with the action as the client payload', function (string $fixture, NextActionType $type): void {
    $body = AdyenFixtures::json($fixture);
    $result = adyenResults()->payment(200, $body);

    expect($result->nextAction?->type)->toBe($type)
        ->and($result->nextAction?->clientPayload)->toBe($body['action']);
})->with([
    ['payments-redirect', NextActionType::Redirect],
    ['payments-identify', NextActionType::ThreeDsFingerprint],
    ['payments-challenge', NextActionType::ThreeDsChallenge],
]);

it('marks answers transient on the header or error 703, never on success', function (): void {
    expect(AdyenResults::isTransient(500, [], 'true'))->toBeTrue()
        ->and(AdyenResults::isTransient(409, AdyenFixtures::json('error-409-transient'), null))->toBeTrue()
        ->and(AdyenResults::isTransient(422, AdyenFixtures::json('error-422-704'), null))->toBeFalse()
        ->and(AdyenResults::isTransient(500, [], null))->toBeFalse()
        ->and(AdyenResults::isTransient(200, [], 'true'))->toBeFalse();
});

it('keeps the transient flag on an unknown result', function (): void {
    expect(adyenResults()->payment(500, [], true)->transient)->toBeTrue();
});

it('answers pending for accepted operations, failed for 4xx and unknown for 5xx', function (): void {
    $results = adyenResults();

    expect($results->operation(201, AdyenFixtures::json('modification-received')))
        ->status->toBe(OperationStatus::Pending)
        ->reference->toBe('JDD6LKT8MBLZNN84')
        ->and($results->operation(422, AdyenFixtures::json('error-422-validation'))->status)->toBe(OperationStatus::Failed)
        ->and($results->operation(503, [])->status)->toBe(OperationStatus::Unknown)
        ->and($results->operation(0, [])->status)->toBe(OperationStatus::Unknown);
});

it('reads expiry dates', function (?string $value, array $expected): void {
    expect(AdyenResults::expiry($value))->toBe($expected);
})->with([
    ['3/2030', [3, 2030]],
    ['12/2031', [12, 2031]],
    ['13/2030', [null, null]],
    ['2030-03', [null, null]],
    [null, [null, null]],
]);
