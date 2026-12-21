<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The GatewayEventModel `replicating` Eloquent event.
 */
final class GatewayEventReplicatingEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public GatewayEventModel $gatewayEvent) {}

    public function model(): Model
    {
        return $this->gatewayEvent;
    }

    public function hook(): string
    {
        return 'replicating';
    }
}
