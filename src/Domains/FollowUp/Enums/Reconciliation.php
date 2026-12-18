<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Enums;

/**
 * What the last remote status check of a follow-up found (AC 53):
 *
 * - `matched`: the remote holds this payment's record, in a final state;
 * - `pending`: it holds it, but its state is not final yet (checked again);
 * - `not_found`: it holds nothing (never authorises a resend);
 * - `mismatch`: it holds a record that is not this payment's;
 * - `failed`: the lookup was refused for good (a permanent 4xx);
 * - `unavailable`: the lookup failed for now (checked again).
 */
enum Reconciliation: string
{
    case Matched = 'matched';
    case Pending = 'pending';
    case NotFound = 'not_found';
    case Mismatch = 'mismatch';
    case Failed = 'failed';
    case Unavailable = 'unavailable';

    /**
     * Whether another check may change the answer.
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::Matched, self::Mismatch, self::Failed], true);
    }

    /**
     * The answers worth checking again.
     *
     * @return list<string>
     */
    public static function open(): array
    {
        return [self::Pending->value, self::NotFound->value, self::Unavailable->value];
    }
}
