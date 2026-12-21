<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * An operator recovery of a follow-up is about to be previewed or applied.
 */
final class FollowUpRecoveringActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public int $followUpId,
        public string $name,
        public ?string $confirmation,
        public bool $apply,
    ) {}
}
