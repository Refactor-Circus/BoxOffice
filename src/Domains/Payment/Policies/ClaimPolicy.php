<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Payment\Models\ClaimModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Policies\Policy;

/**
 * A payment's claims on its payables: reading one needs
 * `view` on the payment. Claims are written only by BoxOffice's actions.
 */
class ClaimPolicy extends Policy
{
    public function viewAny(Model $user, PaymentModel $payment): bool
    {
        return $this->allowsOnParent($user, 'view', $payment);
    }

    public function view(Model $user, ClaimModel $claim): bool
    {
        return $this->allowsOnParent($user, 'view', $claim->payment);
    }
}
