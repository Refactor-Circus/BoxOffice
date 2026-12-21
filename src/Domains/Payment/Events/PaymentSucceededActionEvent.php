<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ReceiptData;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A payment reached `succeeded`: the funds are taken. Carries the receipt for the host to render (D-12). Dispatched by RecordPaymentResultAction after commit; a throwing listener is reported without undoing the transition.
 */
final class PaymentSucceededActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public PaymentSnapshot $payment,
        public ReceiptData $receipt,
    ) {}
}
