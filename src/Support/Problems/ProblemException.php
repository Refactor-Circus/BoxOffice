<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Problems;

/**
 * An exception that answers as an RFC 9457 problem document: a stable
 * machine-readable type (`payment_declined`, `gateway_unavailable`, ...),
 * its HTTP status and any extra members. The exception's message is the
 * document's `detail`.
 */
interface ProblemException
{
    /**
     * The problem type, without its `urn:box-office:problem:` prefix.
     */
    public function problemType(): string;

    public function status(): int;

    /**
     * Extra members of the document. Ids only: never personal data, tokens
     * or payloads.
     *
     * @return array<string, mixed>
     */
    public function extensions(): array;
}
