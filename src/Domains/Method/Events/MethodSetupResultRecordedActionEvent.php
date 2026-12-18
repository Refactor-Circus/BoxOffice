<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A result was recorded on a method setup (or ignored as a repeat or out of order); the setup holds what was recorded.
 */
final class MethodSetupResultRecordedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public MethodSetupModel $setup,
    ) {}
}
