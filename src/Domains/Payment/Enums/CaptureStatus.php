<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Enums;

/**
 * Where a capture is: sent and awaiting the gateway (`pending`), done,
 * refused, or with an outcome nobody knows yet (`unknown`, never re-sent
 * blindly).
 */
enum CaptureStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Unknown = 'unknown';
}
