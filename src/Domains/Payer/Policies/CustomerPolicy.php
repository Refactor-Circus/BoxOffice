<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payer\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Support\Policies\Policy;

/**
 * A payer may see their own gateway customer records; `manage_any_method`
 * sees anyone's. They are written only by BoxOffice's actions.
 */
class CustomerPolicy extends Policy
{
    public function viewAny(Model $user): bool
    {
        return $this->holds($user, 'manage_any_method');
    }

    public function view(Model $user, CustomerModel $customer): bool
    {
        return $this->isPayer($user, $customer) || $this->holds($user, 'manage_any_method');
    }
}
