<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A request's response was stored under its idempotency key, ready to replay.
 */
final class IdempotencyKeyCompletedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public IdempotencyKeyModel $idempotencyKey,
    ) {}
}
