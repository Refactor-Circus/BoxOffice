<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ReleaseIdempotencyKeyAction` threw after it announced
 * `IdempotencyKeyReleasingActionEvent`. Carries what that event does, plus
 * the exception, which still reaches the caller.
 */
final class IdempotencyKeyReleasingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public IdempotencyKeyModel $idempotencyKey,
    ) {}
}
