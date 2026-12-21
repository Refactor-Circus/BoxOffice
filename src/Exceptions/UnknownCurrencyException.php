<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Exceptions;

/**
 * A currency code that is not an ISO 4217 currency with a minor unit.
 */
final class UnknownCurrencyException extends BoxOfficeException
{
    protected int $status = 422;

    public static function forCode(string $code): self
    {
        return new self(sprintf('[%s] is not an ISO 4217 currency code.', $code));
    }

    /**
     * Codes such as XAU (gold), XDR or XXX are in ISO 4217 but have no minor
     * unit, so they are not money BoxOffice can take.
     */
    public static function withoutMinorUnit(string $code): self
    {
        return new self(sprintf('[%s] has no minor unit, so it cannot be used for payments.', $code));
    }
}
