<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A stored gateway event was processed; its `status` says what came of it.
 */
final class GatewayEventProcessedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public GatewayEventModel $event,
    ) {}
}
