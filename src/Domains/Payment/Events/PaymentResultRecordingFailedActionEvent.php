<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `RecordPaymentResultAction` threw after it announced
 * `PaymentResultRecordingActionEvent`. Carries what that event does, plus
 * the exception, which still reaches the caller.
 */
final class PaymentResultRecordingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public PaymentSnapshot $payment,
        public PaymentStatus $proposed,
    ) {}
}
