<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The FollowUpModel `replicating` Eloquent event.
 */
final class FollowUpReplicatingEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public FollowUpModel $followUp) {}

    public function model(): Model
    {
        return $this->followUp;
    }

    public function hook(): string
    {
        return 'replicating';
    }
}
