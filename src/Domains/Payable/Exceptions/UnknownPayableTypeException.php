<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payable\Exceptions;

use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;

/**
 * A payable type that `box-office.payables` does not list, or whose class
 * does not implement `Payable`. HTTP and MCP input is validated against the
 * registered types first (a field-keyed error under `payable_type`), so this
 * reaches only host code.
 */
final class UnknownPayableTypeException extends BoxOfficeException
{
    protected int $status = 422;

    public static function named(string $type): self
    {
        return new self(sprintf('The payable type [%s] is not registered in box-office.payables.', $type));
    }
}
