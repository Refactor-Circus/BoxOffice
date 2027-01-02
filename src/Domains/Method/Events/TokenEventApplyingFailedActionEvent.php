<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\TokenEvent;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ApplyTokenEventAction` threw after it announced
 * `TokenEventApplyingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class TokenEventApplyingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $gateway,
        public ?TokenEvent $event,
    ) {}
}
