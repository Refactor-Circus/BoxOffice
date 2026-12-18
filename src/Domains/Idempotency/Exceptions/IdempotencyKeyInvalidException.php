<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Exceptions;

use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;
use RefactorCircus\BoxOffice\Support\Problems\ProblemException;

/**
 * The `Idempotency-Key` header is empty, longer than 255 characters, or
 * holds something other than visible ASCII. Answers 400
 * `idempotency_key_invalid`.
 */
final class IdempotencyKeyInvalidException extends BoxOfficeException implements ProblemException
{
    protected int $status = 400;

    public static function make(): self
    {
        return new self('The Idempotency-Key header must be 1 to 255 visible ASCII characters.');
    }

    public function problemType(): string
    {
        return 'idempotency_key_invalid';
    }
}
