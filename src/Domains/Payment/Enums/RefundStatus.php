<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Enums;

/**
 * Where a refund is: sent and awaiting the gateway (`pending`), done,
 * refused, called off, or with an outcome nobody knows yet (`unknown`, never
 * re-sent blindly).
 */
enum RefundStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Canceled = 'canceled';
    case Unknown = 'unknown';
}
