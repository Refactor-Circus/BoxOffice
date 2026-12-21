<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The MethodModel `forceDeleting` Eloquent event.
 */
final class MethodForceDeletingEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public MethodModel $method) {}

    public function model(): Model
    {
        return $this->method;
    }

    public function hook(): string
    {
        return 'forceDeleting';
    }
}
