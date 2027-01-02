<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `CancelPaymentAction` threw after it announced
 * `PaymentCancelRequestingActionEvent`. Carries what that event does, plus
 * the exception, which still reaches the caller.
 */
final class PaymentCancelRequestingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public PaymentSnapshot $payment,
        public ?string $reason,
    ) {}
}
