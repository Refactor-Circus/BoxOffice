<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Events;

use Carbon\CarbonInterface;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `PruneGatewayEventsAction` threw after it announced
 * `GatewayEventsPruningActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class GatewayEventsPruningFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public CarbonInterface $before,
    ) {}
}
