<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `RecoverPaymentAction` threw after it announced
 * `PaymentRecoveringActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class PaymentRecoveringFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $paymentId,
        public ?string $confirmation,
        public bool $apply,
    ) {}
}
