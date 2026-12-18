<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A payment with a gateway client session is about to be created.
 */
final class PaymentSessionCreatingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $payableType,
        public string $payerType,
        public string $payerId,
    ) {}
}
