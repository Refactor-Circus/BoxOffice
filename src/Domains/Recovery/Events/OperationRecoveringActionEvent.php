<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * An operator recovery of a capture or refund is about to be previewed or applied.
 */
final class OperationRecoveringActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $operationId,
        public ?string $confirmation,
        public bool $apply,
    ) {}
}
