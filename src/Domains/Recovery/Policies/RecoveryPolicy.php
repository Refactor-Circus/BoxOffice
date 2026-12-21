<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\BoxOffice\Support\Policies\Policy;

/**
 * A recovery is part of its payment's record: reading one needs `view` on
 * the payment; listing them across payments is for operators with
 * `view_operations`. Recoveries are append-only and made only by the
 * console commands, so nobody may change or delete one.
 */
class RecoveryPolicy extends Policy
{
    public function viewAny(Model $user, ?PaymentModel $payment = null): bool
    {
        if ($payment === null) {
            return $this->holds($user, 'view_operations');
        }

        return $this->allowsOnParent($user, 'view', $payment);
    }

    public function view(Model $user, RecoveryModel $recovery): bool
    {
        return $this->allowsOnParent($user, 'view', $recovery->payment);
    }

    public function update(Model $user, RecoveryModel $recovery): bool
    {
        return false;
    }

    public function delete(Model $user, RecoveryModel $recovery): bool
    {
        return false;
    }
}
