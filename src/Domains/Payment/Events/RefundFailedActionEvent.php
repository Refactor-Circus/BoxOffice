<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A refund failed, or a refund that had succeeded was reversed by the gateway. Dispatched by RecordRefundResultAction after commit.
 */
final class RefundFailedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public RefundModel $refund,
        public PaymentSnapshot $payment,
    ) {}
}
