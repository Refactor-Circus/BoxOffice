<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The RecoveryModel `deleting` Eloquent event.
 */
final class RecoveryDeletingEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public RecoveryModel $recovery) {}

    public function model(): Model
    {
        return $this->recovery;
    }

    public function hook(): string
    {
        return 'deleting';
    }
}
