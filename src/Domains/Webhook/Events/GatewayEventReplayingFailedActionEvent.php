<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ReplayGatewayEventAction` threw after it announced
 * `GatewayEventReplayingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class GatewayEventReplayingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $publicId,
        public bool $force,
    ) {}
}
