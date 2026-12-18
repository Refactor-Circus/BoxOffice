<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\BoxOffice\Support\Policies\Policy;

/**
 * Listing every dispute needs `view_disputes`. One dispute is visible to
 * whoever may see its payment, or holds `view_disputes`. Disputes are
 * written only from gateway notifications.
 */
class DisputePolicy extends Policy
{
    public function viewAny(Model $user): bool
    {
        return $this->holds($user, 'view_disputes');
    }

    public function view(Model $user, DisputeModel $dispute): bool
    {
        return $this->holds($user, 'view_disputes') || $this->allowsOnParent($user, 'view', $dispute->payment);
    }
}
