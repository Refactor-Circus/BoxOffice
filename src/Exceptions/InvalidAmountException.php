<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Exceptions;

/**
 * An amount that is not a whole number of minor units, or that overflows
 * one.
 */
final class InvalidAmountException extends BoxOfficeException
{
    protected int $status = 422;

    public static function notMinorUnits(mixed $value): self
    {
        return new self(sprintf('An amount must be an integer number of minor units, not [%s].', get_debug_type($value)));
    }

    public static function malformed(): self
    {
        return new self('An amount must be {"value": integer, "currency": "XXX"}.');
    }

    public static function overflow(): self
    {
        return new self('The amount is too large to hold in minor units.');
    }
}
