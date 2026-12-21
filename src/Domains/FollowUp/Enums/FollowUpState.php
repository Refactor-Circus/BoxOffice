<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Enums;

/**
 * Where a follow-up is: waiting (`pending`), leased to a delivery
 * (`sending`), done (`delivered`), with an outcome nobody knows (`unknown`,
 * never retried blindly), or given up (`failed`).
 */
enum FollowUpState: string
{
    case Pending = 'pending';
    case Sending = 'sending';
    case Delivered = 'delivered';
    case Unknown = 'unknown';
    case Failed = 'failed';
}
