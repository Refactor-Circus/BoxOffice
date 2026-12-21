<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Contracts;

use RefactorCircus\BoxOffice\Domains\FollowUp\Data\FollowUpOutcome;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;

/**
 * A named side effect of a secured payment (an ERP push, a receipt, a
 * fulfilment call), registered in `box-office.follow_ups.handlers` by name.
 * When a payment is secured, one `follow_ups` row is written for every
 * handler that applies, in the payment's transaction; a queued job
 * delivers it after commit, under a lease.
 */
interface FollowUp
{
    /**
     * Whether the payment needs this follow-up. Runs inside the payment's
     * transaction: read only, call nothing remote.
     */
    public function appliesTo(PaymentModel $payment): bool;

    /**
     * Deliver it, outside any transaction, and say how it went. An outcome
     * nobody can know (a timeout after sending) is `uncertain`, never
     * retried blindly.
     */
    public function deliver(PaymentModel $payment, FollowUpModel $followUp): FollowUpOutcome;

    /**
     * How long one delivery may take, in seconds; the lease is at least
     * this plus a minute.
     */
    public function timeout(): int;
}
