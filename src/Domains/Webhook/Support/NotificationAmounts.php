<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Support;

use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * A notification's amount in ISO 4217 minor units. Drivers report amounts
 * as their gateway counts them; a gateway whose `minorUnits()` differs for
 * the currency is scaled back. An amount the ISO exponent cannot express
 * exactly is kept as the gateway gave it, so it fails the amount check and
 * the event is stored as `mismatch` rather than rounded.
 */
final class NotificationAmounts
{
    public static function toIso(?Money $amount, Gateway $gateway): ?Money
    {
        if (! $amount instanceof Money) {
            return null;
        }

        $iso = $amount->currency->exponent();
        $exponent = $amount->currency->exponent($gateway->minorUnits($amount->currency));

        if ($exponent === $iso) {
            return $amount;
        }

        if ($exponent < $iso) {
            return Money::of($amount->minor * (10 ** ($iso - $exponent)), $amount->currency);
        }

        $divisor = 10 ** ($exponent - $iso);

        return $amount->minor % $divisor === 0 ? Money::of(intdiv($amount->minor, $divisor), $amount->currency) : $amount;
    }
}
