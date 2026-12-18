<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Enums;

/**
 * What recording a result did to a payment: moved it (`applied`), found it
 * already there (`repeated`), refused a move the transition table does not
 * allow (`out_of_order`, such as a late `requires_action` after
 * `succeeded`), or ignored a result for another gateway payment
 * (`reference_mismatch`). The webhook inbox stores the last two on the
 * triggering event (`ignored_out_of_order`, `reference_mismatch`).
 */
enum ResultOutcome: string
{
    case Applied = 'applied';
    case Repeated = 'repeated';
    case OutOfOrder = 'out_of_order';
    case ReferenceMismatch = 'reference_mismatch';

    /**
     * The reason a webhook event stores when its result was ignored.
     */
    public function eventErrorCode(): ?string
    {
        return match ($this) {
            self::OutOfOrder => 'ignored_out_of_order',
            self::ReferenceMismatch => 'reference_mismatch',
            default => null,
        };
    }
}
