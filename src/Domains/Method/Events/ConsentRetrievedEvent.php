<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Method\Models\ConsentModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The ConsentModel `retrieved` Eloquent event.
 */
final class ConsentRetrievedEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public ConsentModel $consent) {}

    public function model(): Model
    {
        return $this->consent;
    }

    public function hook(): string
    {
        return 'retrieved';
    }
}
