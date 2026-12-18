<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * An idempotency key was reserved, or found already held (`wasRecentlyCreated` tells which).
 */
final class IdempotencyKeyReservedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public IdempotencyKeyModel $idempotencyKey,
    ) {}
}
