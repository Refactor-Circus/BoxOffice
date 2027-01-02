<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `CreatePaymentSessionAction` threw after it announced
 * `PaymentSessionCreatingActionEvent`. Carries what that event does, plus
 * the exception, which still reaches the caller.
 */
final class PaymentSessionCreatingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $payableType,
        public string $payerType,
        public string $payerId,
    ) {}
}
