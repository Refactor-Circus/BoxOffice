<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A follow-up delivery's outcome (or an operator's, without an attempt) is about to be recorded.
 */
final class FollowUpOutcomeRecordingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public int $followUpId,
        public string $outcome,
        public ?string $attemptId,
    ) {}
}
