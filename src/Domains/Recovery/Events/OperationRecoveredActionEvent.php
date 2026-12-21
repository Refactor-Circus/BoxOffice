<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * An operator recovery of a capture or refund was previewed or applied; its recoveries row.
 */
final class OperationRecoveredActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public RecoveryModel $recovery,
    ) {}
}
