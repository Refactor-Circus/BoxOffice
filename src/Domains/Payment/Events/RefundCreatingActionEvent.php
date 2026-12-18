<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\RefundReason;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A refund of a payment's captured funds is about to be requested: the amount asked for (null: everything refundable) and why.
 */
final class RefundCreatingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public PaymentSnapshot $payment,
        public ?Money $amount,
        public ?RefundReason $reason,
    ) {}
}
