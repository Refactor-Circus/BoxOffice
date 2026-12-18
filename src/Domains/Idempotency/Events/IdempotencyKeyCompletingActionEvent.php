<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Idempotency\Data\CompleteIdempotencyKeyData;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A request finished: its response is about to be stored under its idempotency key.
 */
final class IdempotencyKeyCompletingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public IdempotencyKeyModel $idempotencyKey,
        public CompleteIdempotencyKeyData $data,
    ) {}
}
