<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ReceiptData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A refund succeeded: the money is on its way back to the payer. Carries the payment's receipt for the host to render (D-12). Dispatched by RecordRefundResultAction after commit.
 */
final class RefundSucceededActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public RefundModel $refund,
        public PaymentSnapshot $payment,
        public ReceiptData $receipt,
    ) {}
}
