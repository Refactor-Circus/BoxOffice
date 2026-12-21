<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The IdempotencyKeyModel `retrieved` Eloquent event.
 */
final class IdempotencyKeyRetrievedEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public IdempotencyKeyModel $idempotencyKey) {}

    public function model(): Model
    {
        return $this->idempotencyKey;
    }

    public function hook(): string
    {
        return 'retrieved';
    }
}
