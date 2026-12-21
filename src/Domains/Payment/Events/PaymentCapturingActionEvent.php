<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A capture of an authorised payment is about to be requested: the amount asked for (null: everything capturable) and whether it is the last.
 */
final class PaymentCapturingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public PaymentSnapshot $payment,
        public ?Money $amount,
        public bool $final,
    ) {}
}
