<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A capture was requested and its answer recorded; the capture says whether it succeeded, is pending at the gateway, failed or is unknown.
 */
final class PaymentCapturedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public PaymentSnapshot $payment,
        public CaptureModel $capture,
    ) {}
}
