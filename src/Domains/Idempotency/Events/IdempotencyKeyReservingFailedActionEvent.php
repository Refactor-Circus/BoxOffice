<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Idempotency\Data\ReserveIdempotencyKeyData;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ReserveIdempotencyKeyAction` threw after it announced
 * `IdempotencyKeyReservingActionEvent`. Carries what that event does, plus
 * the exception, which still reaches the caller.
 */
final class IdempotencyKeyReservingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ReserveIdempotencyKeyData $data,
    ) {}
}
