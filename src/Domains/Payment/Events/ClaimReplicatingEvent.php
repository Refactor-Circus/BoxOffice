<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Models\ClaimModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The ClaimModel `replicating` Eloquent event.
 */
final class ClaimReplicatingEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public ClaimModel $claim) {}

    public function model(): Model
    {
        return $this->claim;
    }

    public function hook(): string
    {
        return 'replicating';
    }
}
