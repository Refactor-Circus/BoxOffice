<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Enums;

/**
 * What a token lifecycle notification says happened to a stored method's
 * token: stored (or found already stored), updated by the gateway or the
 * card network (a new expiry, a network token), or disabled.
 */
enum TokenEvent: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Disabled = 'disabled';
}
