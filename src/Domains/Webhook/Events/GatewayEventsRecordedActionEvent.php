<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * Notifications were stored in the webhook inbox; `stored` lists the public
 * ids of the events new to it (a redelivery adds none).
 */
final class GatewayEventsRecordedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  list<string>  $stored
     */
    public function __construct(
        public string $gateway,
        public array $stored,
    ) {}
}
