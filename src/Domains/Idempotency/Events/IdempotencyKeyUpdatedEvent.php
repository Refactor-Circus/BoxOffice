<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The IdempotencyKeyModel `updated` Eloquent event.
 */
final class IdempotencyKeyUpdatedEvent implements ModelLifecycleEvent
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
        return 'updated';
    }
}
