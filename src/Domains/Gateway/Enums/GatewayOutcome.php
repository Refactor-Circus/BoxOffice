<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Enums;

/**
 * What a gateway said about an authorisation, a confirmation or a method
 * setup, in the package's own words.
 *
 * `unknown` means the request may have reached the gateway but its outcome
 * is not known (a timeout after sending, a 5xx): it is never sent again
 * blindly. `not_sent` means it certainly never left (a connection refused
 * before anything was written), so it is safe to try again.
 */
enum GatewayOutcome: string
{
    case Authorised = 'authorised';
    case Pending = 'pending';
    case ActionRequired = 'action_required';
    case Refused = 'refused';
    case Unknown = 'unknown';
    case NotSent = 'not_sent';

    /**
     * Whether the gateway now holds or has taken the funds (or, for a setup,
     * has stored the method).
     */
    public function isAuthorised(): bool
    {
        return $this === self::Authorised;
    }

    /**
     * Whether the request may have reached the gateway.
     */
    public function wasSent(): bool
    {
        return $this !== self::NotSent;
    }
}
