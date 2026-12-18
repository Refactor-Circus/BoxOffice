<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Enums;

/**
 * Whether to save the payment's method for later: not at all, for the payer
 * to reuse while present (`on_session`), or for charges made without them
 * (`off_session`).
 */
enum SetupFutureUsage: string
{
    case None = 'none';
    case OnSession = 'on_session';
    case OffSession = 'off_session';
}
