<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenNotificationParser;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenOptions;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\TokenEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Tests\Fixtures\Adyen\AdyenFixtures;
use Symfony\Component\HttpKernel\Exception\HttpException;

function adyenParser(?string $key = AdyenFixtures::HMAC_KEY, ?string $previousKey = null, ?string $tokenKey = AdyenFixtures::HMAC_KEY, bool $live = false, string $merchant = AdyenFixtures::MERCHANT): AdyenNotificationParser
{
    return new AdyenNotificationParser(new AdyenOptions(
        merchantAccount: $merchant,
        environment: $live ? 'live' : 'test',
        liveUrlPrefix: 'abc',
        webhookHmacKey: $key,
        webhookPreviousHmacKey: $previousKey,
        tokenWebhookHmacKey: $tokenKey,
        appInProduction: $live,
    ));
}

/**
 * @param  Closure(): mixed  $callback
 */
function adyenHttpStatus(Closure $callback): ?int
{
    try {
        $callback();
    } catch (HttpException $exception) {
        return $exception->getStatusCode();
    }

    return null;
}

it('reads a signed AUTHORISATION item', function (): void {
    $notifications = adyenParser()->parse(AdyenFixtures::request(AdyenFixtures::notification()));

    expect($notifications)->toHaveCount(1)
        ->and($notifications[0])
        ->category->toBe(EventCategory::Payment)
        ->type->toBe('AUTHORISATION')
        ->success->toBeTrue()
        ->reference->toBe('QFQTPCQ8HXSKGK82')
        ->originalReference->toBeNull()
        ->merchantReference->toBe('pay_01conformance')
        ->account->toBe('TestMerchant')
        ->environment->toBe('test')
        ->and($notifications[0]->amount?->equals(Money::of(1000, 'USD')))->toBeTrue()
        ->and($notifications[0]->occurredAt->format(DATE_ATOM))->toBe('2026-12-18T10:00:00+01:00');
});

it('accepts the previous key during a rotation', function (): void {
    expect(adyenParser(key: AdyenFixtures::OTHER_KEY, previousKey: AdyenFixtures::HMAC_KEY)->parse(AdyenFixtures::request(AdyenFixtures::notification())))->toHaveCount(1);
});

it('answers 503 when no key is configured', function (): void {
    expect(adyenHttpStatus(fn () => adyenParser(key: null)->parse(AdyenFixtures::request(AdyenFixtures::notification()))))->toBe(503)
        ->and(adyenHttpStatus(fn () => adyenParser(tokenKey: null)->parse(AdyenFixtures::tokenRequest(AdyenFixtures::json('token-created')))))->toBe(503);
});

it('answers 403 on a bad signature', function (): void {
    expect(adyenHttpStatus(fn () => adyenParser()->parse(AdyenFixtures::request(AdyenFixtures::notification(key: AdyenFixtures::OTHER_KEY)))))->toBe(403);
});

it('answers 403 when the live flag does not match the environment', function (): void {
    expect(adyenHttpStatus(fn () => adyenParser()->parse(AdyenFixtures::request(AdyenFixtures::notification(live: 'true')))))->toBe(403)
        ->and(adyenHttpStatus(fn () => adyenParser(live: true)->parse(AdyenFixtures::request(AdyenFixtures::notification(live: 'false')))))->toBe(403)
        ->and(adyenParser(live: true)->parse(AdyenFixtures::request(AdyenFixtures::notification(live: 'true'))))->toHaveCount(1);
});

it('acknowledges and drops items for another merchant account', function (): void {
    expect(adyenParser()->parse(AdyenFixtures::request(AdyenFixtures::notification(['merchantAccountCode' => 'OtherMerchant']))))->toBe([]);
});

it('takes 1 to 100 items', function (): void {
    $item = AdyenFixtures::notification()['notificationItems'][0];

    expect(adyenHttpStatus(fn () => adyenParser()->parse(AdyenFixtures::request(['live' => 'false', 'notificationItems' => []]))))->toBe(400)
        ->and(adyenHttpStatus(fn () => adyenParser()->parse(AdyenFixtures::request(['live' => 'false', 'notificationItems' => array_fill(0, 101, $item)]))))->toBe(400)
        ->and(adyenParser()->parse(AdyenFixtures::request(['live' => 'false', 'notificationItems' => array_fill(0, 100, $item)])))->toHaveCount(100);
});

it('refuses a body it cannot read', function (): void {
    expect(adyenHttpStatus(fn () => adyenParser()->parse(AdyenFixtures::request(['hello' => 'world']))))->toBe(400);
});

it('acknowledges with [accepted]', function (): void {
    $response = adyenParser()->acknowledge();

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getContent())->toBe('[accepted]');
});

it('derives the dedupe key from event code, references, success and merchant account', function (): void {
    $item = ['eventCode' => 'CAPTURE', 'pspReference' => 'A', 'originalReference' => 'B', 'success' => 'true', 'merchantAccountCode' => 'M', 'eventDate' => '2026-01-01T00:00:00Z'];

    expect(AdyenNotificationParser::dedupeKey($item))->toBe(hash('sha256', 'CAPTURE:A:B:true:M'))
        ->and(AdyenNotificationParser::dedupeKey([...$item, 'eventDate' => '2026-02-02T00:00:00Z']))->toBe(AdyenNotificationParser::dedupeKey($item))
        ->and(AdyenNotificationParser::dedupeKey([...$item, 'success' => 'false']))->not->toBe(AdyenNotificationParser::dedupeKey($item));
});

it('routes event codes to categories', function (string $eventCode, EventCategory $category): void {
    expect(AdyenNotificationParser::category($eventCode))->toBe($category);
})->with([
    ['AUTHORISATION', EventCategory::Payment],
    ['CAPTURE', EventCategory::Capture],
    ['CAPTURE_FAILED', EventCategory::Capture],
    ['CANCELLATION', EventCategory::Cancel],
    ['CANCEL_OR_REFUND', EventCategory::Cancel],
    ['REFUND', EventCategory::Refund],
    ['REFUND_FAILED', EventCategory::Refund],
    ['REFUNDED_REVERSED', EventCategory::Refund],
    ['NOTIFICATION_OF_CHARGEBACK', EventCategory::Dispute],
    ['CHARGEBACK', EventCategory::Dispute],
    ['CHARGEBACK_REVERSED', EventCategory::Dispute],
    ['SECOND_CHARGEBACK', EventCategory::Dispute],
    ['PREARBITRATION_WON', EventCategory::Dispute],
    ['PREARBITRATION_LOST', EventCategory::Dispute],
    ['REPORT_AVAILABLE', EventCategory::Other],
]);

it('reads CANCEL_OR_REFUND as a refund when Adyen refunded', function (): void {
    expect(AdyenNotificationParser::category('CANCEL_OR_REFUND', ['modification.action' => 'refund']))->toBe(EventCategory::Refund);
});

it('normalises success: failure and reversal events did not succeed', function (): void {
    expect(AdyenNotificationParser::succeeded('CAPTURE', true))->toBeTrue()
        ->and(AdyenNotificationParser::succeeded('CAPTURE_FAILED', true))->toBeFalse()
        ->and(AdyenNotificationParser::succeeded('REFUND_FAILED', true))->toBeFalse()
        ->and(AdyenNotificationParser::succeeded('REFUNDED_REVERSED', true))->toBeFalse()
        ->and(AdyenNotificationParser::succeeded('AUTHORISATION', false))->toBeFalse();
});

it('reads a refund item with its original reference and a dispute with its status', function (): void {
    $refund = adyenParser()->parse(AdyenFixtures::request(AdyenFixtures::notification(['eventCode' => 'REFUND', 'pspReference' => 'REF1', 'originalReference' => 'QFQTPCQ8HXSKGK82'])))[0];
    $dispute = adyenParser()->parse(AdyenFixtures::request(AdyenFixtures::notification([
        'eventCode' => 'NOTIFICATION_OF_CHARGEBACK',
        'pspReference' => 'DSP1',
        'originalReference' => 'QFQTPCQ8HXSKGK82',
        'reason' => 'Fraudulent transaction',
        'additionalData' => ['defensePeriodEndsAt' => '2027-01-10T00:00:00+00:00'],
    ])))[0];

    expect($refund)->category->toBe(EventCategory::Refund)->reference->toBe('REF1')->originalReference->toBe('QFQTPCQ8HXSKGK82')
        ->and($dispute)->category->toBe(EventCategory::Dispute)->disputeStatus->toBe(DisputeStatus::NeedsResponse)->reason->toBe('Fraudulent transaction')
        ->and($dispute->respondBy?->format('Y-m-d'))->toBe('2027-01-10');
});

it('reads the stored token of an authorisation', function (): void {
    $notification = adyenParser()->parse(AdyenFixtures::request(AdyenFixtures::notification(['additionalData' => [
        'recurring.recurringDetailReference' => 'M5N7TQ4TG5PFWR50',
        'recurring.shopperReference' => 'cus_01',
        'cardSummary' => '1111',
        'expiryDate' => '8/2028',
    ]])))[0];

    expect($notification)->token->toBe('M5N7TQ4TG5PFWR50')->customerReference->toBe('cus_01')
        ->and($notification->method?->lastFour)->toBe('1111');
});

it('reads a token webhook signed over its body', function (): void {
    $notifications = adyenParser()->parse(AdyenFixtures::tokenRequest(AdyenFixtures::json('token-created')));

    expect($notifications)->toHaveCount(1)
        ->and($notifications[0])
        ->category->toBe(EventCategory::Token)
        ->tokenEvent->toBe(TokenEvent::Created)
        ->token->toBe('M5N7TQ4TG5PFWR50')
        ->customerReference->toBe('cus_01conformance')
        ->and($notifications[0]->method?->brand)->toBe('visa');
});

it('maps each token webhook type', function (string $type, TokenEvent $event): void {
    $body = [...AdyenFixtures::json('token-created'), 'type' => $type];

    expect(adyenParser()->parse(AdyenFixtures::tokenRequest($body))[0]->tokenEvent)->toBe($event);
})->with([
    ['recurring.token.created', TokenEvent::Created],
    ['recurring.token.alreadyExisting', TokenEvent::Created],
    ['recurring.token.updated', TokenEvent::Updated],
    ['recurring.token.disabled', TokenEvent::Disabled],
]);

it('refuses a token webhook with a bad signature or for another environment', function (): void {
    $body = AdyenFixtures::json('token-created');

    expect(adyenHttpStatus(fn () => adyenParser()->parse(AdyenFixtures::tokenRequest($body, AdyenFixtures::OTHER_KEY))))->toBe(403)
        ->and(adyenHttpStatus(fn () => adyenParser()->parse(AdyenFixtures::tokenRequest([...$body, 'environment' => 'live']))))->toBe(403);
});

it('drops a token webhook for another merchant account', function (): void {
    $body = AdyenFixtures::json('token-created');
    $body['data']['merchantAccount'] = 'OtherMerchant';

    expect(adyenParser()->parse(AdyenFixtures::tokenRequest($body)))->toBe([]);
});
