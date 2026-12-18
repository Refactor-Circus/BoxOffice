<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Initiator;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A payment is about to be created for a payable type. Carries the payer, initiator and stored method id only, never the gateway payload, address or browser data.
 */
final class PaymentCreatingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $payableType,
        public string $payerType,
        public string $payerId,
        public Initiator $initiator,
        public ?string $methodId,
    ) {}
}
