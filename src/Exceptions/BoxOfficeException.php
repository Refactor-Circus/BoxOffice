<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Exceptions;

use RefactorCircus\BoxOffice\Support\Problems\Problem;
use RefactorCircus\BoxOffice\Support\Problems\ProblemException;
use RefactorCircus\Keystone\Exceptions\PackageException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every refusal or failure BoxOffice reports. Catch it for anything from the
 * package, or a subclass for one condition.
 *
 * A subclass that also implements `ProblemException` renders as an RFC 9457
 * problem document (`application/problem+json`, type
 * `urn:box-office:problem:{type}`); any other renders as Keystone's
 * `{"message": ...}`. Laravel's exception handler calls `render()` before
 * any registered renderable, so the choice is made here.
 */
abstract class BoxOfficeException extends PackageException
{
    /**
     * The HTTP status the exception answers with.
     */
    public function status(): int
    {
        return $this->status;
    }

    /**
     * Extra members of the problem document, beside type, title, status and
     * detail. Never personal data, tokens or payloads: ids only.
     *
     * @return array<string, mixed>
     */
    public function extensions(): array
    {
        return [];
    }

    public function render(): Response
    {
        if ($this instanceof ProblemException) {
            return Problem::fromException($this)->toResponse();
        }

        return parent::render();
    }
}
