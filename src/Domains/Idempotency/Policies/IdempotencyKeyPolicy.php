<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Support\Policies\Policy;

/**
 * Idempotency keys are BoxOffice's bookkeeping: they hold encrypted
 * responses and are served on no surface, so nobody may list or read them
 * through the Gate. Operators use the prune command.
 */
class IdempotencyKeyPolicy extends Policy
{
    public function viewAny(Model $user): bool
    {
        return false;
    }

    public function view(Model $user, IdempotencyKeyModel $idempotencyKey): bool
    {
        return false;
    }
}
