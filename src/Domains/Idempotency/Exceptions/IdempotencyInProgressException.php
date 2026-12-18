<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Exceptions;

use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;
use RefactorCircus\BoxOffice\Support\Problems\Problem;
use RefactorCircus\BoxOffice\Support\Problems\ProblemException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A request with this `Idempotency-Key` is still running, or was abandoned
 * while running (its lock is older than `box-office.idempotency.lock_seconds`).
 * Answers 409 `idempotency_in_progress` with `Retry-After`.
 *
 * An abandoned request is never run again by a retry, because it may have
 * reached the gateway; it keeps answering 409 until the prune job or an
 * operator clears the key.
 */
final class IdempotencyInProgressException extends BoxOfficeException implements ProblemException
{
    public const int RETRY_AFTER_SECONDS = 1;

    protected int $status = 409;

    public function __construct(string $message, public readonly bool $abandoned)
    {
        parent::__construct($message);
    }

    public static function running(): self
    {
        return new self('A request with this Idempotency-Key is still in progress. Retry shortly.', false);
    }

    public static function abandoned(): self
    {
        return new self('A request with this Idempotency-Key stopped before it finished. It is not run again; the key is cleared when idempotency keys are pruned.', true);
    }

    public function problemType(): string
    {
        return 'idempotency_in_progress';
    }

    /**
     * @return array{abandoned: bool}
     */
    public function extensions(): array
    {
        return ['abandoned' => $this->abandoned];
    }

    public function render(): Response
    {
        return Problem::fromException($this)->toResponse(null, ['Retry-After' => (string) self::RETRY_AFTER_SECONDS]);
    }
}
