<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Exceptions;

use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;
use RefactorCircus\BoxOffice\Support\Problems\ProblemException;

/**
 * The `Idempotency-Key` was already used for a different request (another
 * body or route parameters) to the same route. Answers 422
 * `idempotency_key_reused`; send a new key for a new request.
 */
final class IdempotencyKeyReusedException extends BoxOfficeException implements ProblemException
{
    protected int $status = 422;

    public static function make(): self
    {
        return new self('This Idempotency-Key was already used for a different request. Use a new key for a new request.');
    }

    public function problemType(): string
    {
        return 'idempotency_key_reused';
    }
}
