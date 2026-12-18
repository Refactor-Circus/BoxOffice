<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A payment reached `requires_capture`: the funds are held for a manual capture. Dispatched by RecordPaymentResultAction after commit.
 */
final class PaymentRequiresCaptureActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public PaymentSnapshot $payment,
    ) {}
}
