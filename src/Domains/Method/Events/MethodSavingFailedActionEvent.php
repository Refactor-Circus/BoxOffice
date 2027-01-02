<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `SaveMethodAction` threw after it announced `MethodSavingActionEvent`.
 * Carries what that event does, plus the exception, which still reaches the
 * caller.
 */
final class MethodSavingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $customerId,
        public string $type,
    ) {}
}
