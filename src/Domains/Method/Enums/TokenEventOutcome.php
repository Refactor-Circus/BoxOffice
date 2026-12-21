<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Enums;

/**
 * What `ApplyTokenEventAction` made of a token notification:
 *
 * - `applied`: a stored method was updated or disabled, or a pending setup
 *   completed with the token;
 * - `unmatched`: no stored method has the token (the webhook inbox holds the
 *   event, and marks it `requires_reconciliation` once it ages);
 * - `ignored`: nothing to do (not a token event, no token, or an update for
 *   a method already removed or disabled, which is never revived).
 */
enum TokenEventOutcome: string
{
    case Applied = 'applied';
    case Unmatched = 'unmatched';
    case Ignored = 'ignored';
}
