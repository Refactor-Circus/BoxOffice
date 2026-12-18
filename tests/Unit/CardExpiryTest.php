<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Domains\Method\Support\CardExpiry;

function cardExpiryAt(string $instant): DateTimeImmutable
{
    return new DateTimeImmutable($instant);
}

it('keeps a card valid through the last day of its expiry month', function (): void {
    expect(CardExpiry::isExpired(12, 2030, cardExpiryAt('2030-12-01T00:00:00Z')))->toBeFalse()
        ->and(CardExpiry::isExpired(12, 2030, cardExpiryAt('2030-12-31T23:59:59Z')))->toBeFalse()
        ->and(CardExpiry::isExpired(12, 2030, cardExpiryAt('2031-02-01T00:00:00Z')))->toBeTrue();
});

it('expires a card only once its month has ended everywhere (UTC-12)', function (): void {
    expect(CardExpiry::expiresAt(12, 2030)->format(DATE_ATOM))->toBe('2031-01-01T00:00:00-12:00')
        ->and(CardExpiry::isExpired(12, 2030, cardExpiryAt('2031-01-01T11:59:59Z')))->toBeFalse()
        ->and(CardExpiry::isExpired(12, 2030, cardExpiryAt('2031-01-01T12:00:00Z')))->toBeTrue();
});

it('gives the same answer for one instant in any timezone', function (string $instant, bool $expired): void {
    expect(CardExpiry::isExpired(6, 2030, cardExpiryAt($instant)))->toBe($expired);
})->with([
    'Kiritimati, before' => ['2030-07-02T01:59:59+14:00', false],
    'UTC, before' => ['2030-07-01T11:59:59+00:00', false],
    'Honolulu, before' => ['2030-07-01T01:59:59-10:00', false],
    'Kiritimati, after' => ['2030-07-02T02:00:00+14:00', true],
    'UTC, after' => ['2030-07-01T12:00:00+00:00', true],
    'Honolulu, after' => ['2030-07-01T02:00:00-10:00', true],
]);

it('reads two-digit years as 20xx', function (): void {
    expect(CardExpiry::expiresAt(1, 30)->format('Y-m'))->toBe('2030-02')
        ->and(CardExpiry::isExpired(1, 30, cardExpiryAt('2030-01-15T00:00:00Z')))->toBeFalse();
});

it('never expires an unknown expiry, and always an impossible one', function (): void {
    $now = cardExpiryAt('2030-01-01T00:00:00Z');

    expect(CardExpiry::isExpired(null, 2030, $now))->toBeFalse()
        ->and(CardExpiry::isExpired(12, null, $now))->toBeFalse()
        ->and(CardExpiry::isExpired(0, 2040, $now))->toBeTrue()
        ->and(CardExpiry::isExpired(13, 2040, $now))->toBeTrue();
});
