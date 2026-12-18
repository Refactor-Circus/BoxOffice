<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A method setup was confirmed at the gateway; its status says the outcome.
 */
final class MethodSetupConfirmedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public MethodSetupModel $setup,
    ) {}
}
