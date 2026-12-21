<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Support\Policies\Policy;

/**
 * The webhook inbox is for operators: reading it needs `view_events`,
 * replaying an event `replay_events`.
 */
class GatewayEventPolicy extends Policy
{
    public function viewAny(Model $user): bool
    {
        return $this->holds($user, 'view_events');
    }

    public function view(Model $user, GatewayEventModel $gatewayEvent): bool
    {
        return $this->holds($user, 'view_events');
    }

    public function replay(Model $user, GatewayEventModel $gatewayEvent): bool
    {
        return $this->holds($user, 'replay_events');
    }
}
