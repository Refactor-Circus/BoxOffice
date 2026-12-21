<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * Verified notifications from a gateway are about to be stored in the webhook inbox.
 */
final class GatewayEventsRecordingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $gateway,
        public int $count,
    ) {}
}
