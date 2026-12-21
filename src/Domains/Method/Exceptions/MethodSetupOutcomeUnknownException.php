<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Exceptions;

use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;

/**
 * A setup or confirmation call failed after it may have been sent: the
 * setup stays `processing` until the gateway's answer arrives by webhook.
 * Reported, never shown to the payer. It carries only the setup's public id
 * and the kind of failure, never the original exception (whose message may
 * hold a request or response body).
 */
final class MethodSetupOutcomeUnknownException extends BoxOfficeException
{
    protected int $status = 500;

    public function __construct(string $message, public readonly string $setupId)
    {
        parent::__construct($message);
    }

    public static function for(string $setupId, string $operation, ?string $failure = null): self
    {
        return new self(sprintf('The outcome of the [%s] call for method setup [%s] is unknown%s.', $operation, $setupId, $failure === null ? '' : ' ('.$failure.')'), $setupId);
    }
}
