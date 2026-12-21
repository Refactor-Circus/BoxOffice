<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Idempotency\Data\ReserveIdempotencyKeyData;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * An idempotency key is about to be reserved (locked) for a request.
 */
final class IdempotencyKeyReservingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public ReserveIdempotencyKeyData $data,
    ) {}
}
