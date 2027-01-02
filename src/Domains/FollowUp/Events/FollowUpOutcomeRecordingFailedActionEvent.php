<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `RecordFollowUpOutcomeAction` threw after it announced
 * `FollowUpOutcomeRecordingActionEvent`. Carries what that event does, plus
 * the exception, which still reaches the caller.
 */
final class FollowUpOutcomeRecordingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public int $followUpId,
        public string $outcome,
        public ?string $attemptId,
    ) {}
}
