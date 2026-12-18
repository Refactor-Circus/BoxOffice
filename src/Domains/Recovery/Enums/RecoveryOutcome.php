<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Enums;

/**
 * How a recovery run ended, as its `recoveries` row records it: shown only
 * (`previewed`), refused by a guard (`refused`), applied (`applied`), or
 * handed to the record action, which found nothing to change
 * (`not_applied`: a repeat or an out-of-order move).
 */
enum RecoveryOutcome: string
{
    case Previewed = 'previewed';
    case Refused = 'refused';
    case Applied = 'applied';
    case NotApplied = 'not_applied';
}
