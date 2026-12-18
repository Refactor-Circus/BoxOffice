<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Enums;

/**
 * The state of a capture, cancel or refund as the gateway reported it.
 * Gateways that confirm operations only by webhook (Adyen) answer
 * `pending`; the webhook settles it.
 */
enum OperationStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Unknown = 'unknown';
}
