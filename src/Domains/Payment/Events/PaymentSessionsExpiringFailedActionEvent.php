<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Carbon\CarbonInterface;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ExpirePaymentSessionsAction` threw after it announced
 * `PaymentSessionsExpiringActionEvent`. Carries what that event does, plus
 * the exception, which still reaches the caller.
 */
final class PaymentSessionsExpiringFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public CarbonInterface $before,
    ) {}
}
