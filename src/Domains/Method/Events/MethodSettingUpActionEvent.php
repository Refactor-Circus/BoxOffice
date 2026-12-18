<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A payment method is about to be set up for a payer. Carries the payer and the method type, never the gateway payload or a bank number.
 */
final class MethodSettingUpActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $payerType,
        public string $payerId,
        public string $type,
    ) {}
}
