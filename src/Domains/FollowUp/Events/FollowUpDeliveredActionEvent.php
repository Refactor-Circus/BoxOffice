<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A follow-up delivery ended (or it was not claimed); the follow-up as it is now.
 */
final class FollowUpDeliveredActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public FollowUpModel $followUp,
    ) {}
}
