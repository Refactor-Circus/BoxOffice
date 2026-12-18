<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A dispute was closed: won, lost or accepted. Dispatched by RecordDisputeAction after commit.
 */
final class DisputeClosedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public DisputeModel $dispute,
    ) {}
}
