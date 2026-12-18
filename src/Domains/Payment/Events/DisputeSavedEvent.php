<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The DisputeModel `saved` Eloquent event.
 */
final class DisputeSavedEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public DisputeModel $dispute) {}

    public function model(): Model
    {
        return $this->dispute;
    }

    public function hook(): string
    {
        return 'saved';
    }
}
