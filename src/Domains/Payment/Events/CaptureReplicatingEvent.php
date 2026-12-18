<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The CaptureModel `replicating` Eloquent event.
 */
final class CaptureReplicatingEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public CaptureModel $capture) {}

    public function model(): Model
    {
        return $this->capture;
    }

    public function hook(): string
    {
        return 'replicating';
    }
}
