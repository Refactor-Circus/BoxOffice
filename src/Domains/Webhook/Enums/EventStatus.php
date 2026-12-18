<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Enums;

/**
 * Where a stored gateway notification is: waiting (`pending`), applied
 * (`processed`), skipped as a duplicate or out of order (`ignored`), refused
 * because its amount, currency, merchant or environment differ (`mismatch`),
 * for a record BoxOffice does not know (`unmatched`, later
 * `requires_reconciliation`), failed, or of a kind BoxOffice does not handle
 * (`unsupported`).
 */
enum EventStatus: string
{
    case Pending = 'pending';
    case Processed = 'processed';
    case Ignored = 'ignored';
    case Mismatch = 'mismatch';
    case Unmatched = 'unmatched';
    case Failed = 'failed';
    case Unsupported = 'unsupported';
    case RequiresReconciliation = 'requires_reconciliation';
}
