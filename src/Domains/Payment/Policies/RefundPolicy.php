<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Support\Policies\Policy;

/**
 * Refunds follow their payment: reading one needs `view` on the payment,
 * making one needs `refund` on it.
 */
class RefundPolicy extends Policy
{
    public function viewAny(Model $user, PaymentModel $payment): bool
    {
        return $this->allowsOnParent($user, 'view', $payment);
    }

    public function view(Model $user, RefundModel $refund): bool
    {
        return $this->allowsOnParent($user, 'view', $refund->payment);
    }

    public function create(Model $user, PaymentModel $payment): bool
    {
        return $this->allowsOnParent($user, 'refund', $payment);
    }
}
