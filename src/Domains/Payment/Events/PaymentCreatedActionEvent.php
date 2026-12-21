<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A payment was created and sent to its gateway, in whatever status it reached.
 */
final class PaymentCreatedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public PaymentSnapshot $payment,
    ) {}
}
