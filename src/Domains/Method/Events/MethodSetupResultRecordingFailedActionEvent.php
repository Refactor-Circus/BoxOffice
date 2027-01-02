<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Method\Enums\SetupStatus;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `RecordMethodSetupResultAction` threw after it announced
 * `MethodSetupResultRecordingActionEvent`. Carries what that event does,
 * plus the exception, which still reaches the caller.
 */
final class MethodSetupResultRecordingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $setupId,
        public SetupStatus $status,
    ) {}
}
