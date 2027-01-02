<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `DeliverFollowUpAction` threw after it announced
 * `FollowUpDeliveringActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class FollowUpDeliveringFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public int $followUpId,
        public string $name,
    ) {}
}
