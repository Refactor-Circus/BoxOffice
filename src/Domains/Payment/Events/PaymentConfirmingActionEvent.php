<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A payment waiting for an action (3-D Secure, a redirect) is about to be confirmed with the client's result.
 */
final class PaymentConfirmingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public PaymentSnapshot $payment,
    ) {}
}
