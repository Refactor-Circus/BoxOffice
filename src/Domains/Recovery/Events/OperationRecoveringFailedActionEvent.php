<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `RecoverOperationAction` threw after it announced
 * `OperationRecoveringActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class OperationRecoveringFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $operationId,
        public ?string $confirmation,
        public bool $apply,
    ) {}
}
