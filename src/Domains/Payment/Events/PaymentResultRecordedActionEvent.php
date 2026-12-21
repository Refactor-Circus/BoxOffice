<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\ResultOutcome;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A gateway result was recorded on a payment: applied, a repeat, refused as out of order, or ignored for a reference mismatch.
 */
final class PaymentResultRecordedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public PaymentSnapshot $payment,
        public ResultOutcome $outcome,
    ) {}
}
