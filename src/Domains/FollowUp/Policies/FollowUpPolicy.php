<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Policies\Policy;

/**
 * A payment's follow-ups: reading one needs
 * `view` on the payment. Follow-ups are written only by BoxOffice's jobs.
 */
class FollowUpPolicy extends Policy
{
    public function viewAny(Model $user, PaymentModel $payment): bool
    {
        return $this->allowsOnParent($user, 'view', $payment);
    }

    public function view(Model $user, FollowUpModel $followUp): bool
    {
        return $this->allowsOnParent($user, 'view', $followUp->payment);
    }
}
