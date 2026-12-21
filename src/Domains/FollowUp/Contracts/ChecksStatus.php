<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Contracts;

use RefactorCircus\BoxOffice\Domains\FollowUp\Data\RemoteStatus;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;

/**
 * A follow-up that can look up what the remote system holds, so an
 * uncertain delivery is settled by evidence instead of a blind resend
 * (AC 53). Polled by `CheckFollowUpStatusJob` while
 * `box-office.follow_ups.status.enabled` is true.
 */
interface ChecksStatus
{
    /**
     * What the remote system holds for this follow-up, or null when it has
     * nothing (`not_found`, which never authorises a resend). Throw on a
     * failed lookup: a permanent 4xx marks the check `failed`, anything else
     * `unavailable` (tried again later).
     */
    public function lookup(PaymentModel $payment, FollowUpModel $followUp): ?RemoteStatus;

    /**
     * Whether the remote record is this payment's (amount, reference, ...);
     * false is a `mismatch` for an operator.
     */
    public function matches(PaymentModel $payment, FollowUpModel $followUp, RemoteStatus $status): bool;
}
