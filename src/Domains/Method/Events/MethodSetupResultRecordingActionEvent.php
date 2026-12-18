<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Method\Enums\SetupStatus;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A gateway result is about to be recorded on a method setup. Carries the setup's public id and the proposed status, never the token.
 */
final class MethodSetupResultRecordingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $setupId,
        public SetupStatus $status,
    ) {}
}
