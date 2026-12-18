<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A method setup was created and sent to the gateway (or an existing one for the same request was found). Its status says where it is; `method` is the saved method once it succeeded.
 */
final class MethodSetUpActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public MethodSetupModel $setup,
    ) {}
}
