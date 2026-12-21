<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * Expired idempotency keys were pruned.
 */
final class IdempotencyKeysPrunedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public int $pruned,
    ) {}
}
