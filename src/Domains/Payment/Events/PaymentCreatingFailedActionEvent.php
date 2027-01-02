<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Initiator;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `CreatePaymentAction` threw after it announced
 * `PaymentCreatingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class PaymentCreatingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $payableType,
        public string $payerType,
        public string $payerId,
        public Initiator $initiator,
        public ?string $methodId,
    ) {}
}
