<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payer\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayScope;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A payer's gateway customer is about to be found or created in a gateway scope. Carries the payer's type and id only.
 */
final class CustomerEnsuringActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $payerType,
        public string $payerId,
        public GatewayScope $scope,
    ) {}
}
