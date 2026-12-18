<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Exceptions;

use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;

/**
 * A gateway name that is not configured under `box-office.gateways`, or
 * whose driver is neither shipped nor registered with `extend()`.
 */
final class UnknownGatewayException extends BoxOfficeException
{
    protected int $status = 500;

    public static function named(string $name): self
    {
        return new self(sprintf('No gateway named [%s] is configured in [box-office.gateways].', $name));
    }

    public static function driver(string $name, string $driver): self
    {
        return new self(sprintf('The [%s] gateway uses the [%s] driver, which is not shipped or registered with extend().', $name, $driver));
    }
}
