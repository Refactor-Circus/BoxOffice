<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Policies\Policy;

/**
 * Captures follow their payment: reading one needs `view` on the payment,
 * making one needs `capture` on it.
 */
class CapturePolicy extends Policy
{
    public function viewAny(Model $user, PaymentModel $payment): bool
    {
        return $this->allowsOnParent($user, 'view', $payment);
    }

    public function view(Model $user, CaptureModel $capture): bool
    {
        return $this->allowsOnParent($user, 'view', $capture->payment);
    }

    public function create(Model $user, PaymentModel $payment): bool
    {
        return $this->allowsOnParent($user, 'capture', $payment);
    }
}
