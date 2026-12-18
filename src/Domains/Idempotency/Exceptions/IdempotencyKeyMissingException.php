<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Exceptions;

use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;
use RefactorCircus\BoxOffice\Support\Problems\ProblemException;

/**
 * A mutating request came without an `Idempotency-Key` header while
 * `box-office.idempotency.required` is on. Answers 400
 * `idempotency_key_missing`.
 */
final class IdempotencyKeyMissingException extends BoxOfficeException implements ProblemException
{
    protected int $status = 400;

    public static function make(): self
    {
        return new self('Send an Idempotency-Key header (1 to 255 visible ASCII characters) with this request.');
    }

    public function problemType(): string
    {
        return 'idempotency_key_missing';
    }
}
