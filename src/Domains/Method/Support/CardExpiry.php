<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * When a card stops being usable. A card is valid through the last day of
 * its expiry month; BoxOffice treats it as expired only once that month has
 * ended everywhere on Earth (at UTC-12), so the server's timezone, the
 * app's timezone and the payer's never refuse a card its issuer still
 * honours. Two-digit years are read as 20xx. A month outside 1 to 12 is
 * expired.
 */
final class CardExpiry
{
    /**
     * The zone in which a calendar month ends last.
     */
    private const string LATEST_ZONE = '-12:00';

    /**
     * The first instant the card is expired.
     */
    public static function expiresAt(int $month, int $year): DateTimeImmutable
    {
        $year = $year < 100 ? 2000 + $year : $year;
        [$year, $month] = $month >= 12 ? [$year + 1, 1] : [$year, $month + 1];

        return new DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00', $year, $month), new DateTimeZone(self::LATEST_ZONE));
    }

    /**
     * Whether a card with this expiry is expired at the given instant. A
     * missing month or year is never expired (not a card, or unknown).
     */
    public static function isExpired(?int $month, ?int $year, DateTimeInterface $now): bool
    {
        if ($month === null || $year === null) {
            return false;
        }

        if ($month < 1 || $month > 12 || $year < 0) {
            return true;
        }

        return $now >= self::expiresAt($month, $year);
    }
}
