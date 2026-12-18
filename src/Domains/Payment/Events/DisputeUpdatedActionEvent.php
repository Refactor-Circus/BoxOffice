<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * An open dispute changed (its status, amount, reason or deadline), or a closed one was reopened. Dispatched by RecordDisputeAction after commit.
 */
final class DisputeUpdatedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public DisputeModel $dispute,
        public ?DisputeStatus $previousStatus,
    ) {}
}
