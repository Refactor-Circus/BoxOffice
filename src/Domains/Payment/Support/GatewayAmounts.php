<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Support;

use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * Amounts as a gateway counts them. Payments, captures and refunds store
 * ISO 4217 minor units; a gateway whose `minorUnits()` differs for a
 * currency (one that counts ISK or JPY in hundredths, say) is sent the
 * amount scaled to its own exponent. An amount that its exponent cannot
 * express exactly is refused under `payable` rather than rounded.
 */
final class GatewayAmounts
{
    /**
     * The amount in the gateway's minor units.
     *
     * @throws ValidationException
     */
    public static function toGateway(Money $amount, Gateway $gateway, string $field = 'payable'): Money
    {
        $iso = $amount->currency->exponent();
        $exponent = $amount->currency->exponent($gateway->minorUnits($amount->currency));

        if ($exponent === $iso) {
            return $amount;
        }

        if ($exponent > $iso) {
            return Money::of($amount->minor * (10 ** ($exponent - $iso)), $amount->currency);
        }

        $divisor = 10 ** ($iso - $exponent);

        if ($amount->minor % $divisor !== 0) {
            throw ValidationException::withMessages([$field => sprintf('The amount cannot be charged in %s through this gateway: it is not a whole number of the gateway\'s units.', $amount->currencyCode())]);
        }

        return Money::of(intdiv($amount->minor, $divisor), $amount->currency);
    }

    /**
     * Whether the gateway counts the currency as ISO 4217 does.
     */
    public static function matchesIso(Money $amount, Gateway $gateway): bool
    {
        return $amount->currency->exponent($gateway->minorUnits($amount->currency)) === $amount->currency->exponent();
    }
}
