<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentLineModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Policies\Policy;

/**
 * A payment's lines are part of it: reading one needs
 * `view` on the payment. Lines are written only by BoxOffice's actions.
 */
class PaymentLinePolicy extends Policy
{
    public function viewAny(Model $user, PaymentModel $payment): bool
    {
        return $this->allowsOnParent($user, 'view', $payment);
    }

    public function view(Model $user, PaymentLineModel $paymentLine): bool
    {
        return $this->allowsOnParent($user, 'view', $paymentLine->payment);
    }
}
