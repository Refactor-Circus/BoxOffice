<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Method\Models\ConsentModel;
use RefactorCircus\BoxOffice\Support\Policies\Policy;

/**
 * A payer may read their own consents; `manage_any_method` reads anyone's.
 * Consents are append-only and written only by BoxOffice's actions, so
 * nobody may change or delete one.
 */
class ConsentPolicy extends Policy
{
    public function viewAny(Model $user): bool
    {
        return $this->holds($user, 'manage_methods') || $this->holds($user, 'manage_any_method');
    }

    public function view(Model $user, ConsentModel $consent): bool
    {
        return $this->isPayer($user, $consent) || $this->holds($user, 'manage_any_method');
    }

    public function update(Model $user, ConsentModel $consent): bool
    {
        return false;
    }

    public function delete(Model $user, ConsentModel $consent): bool
    {
        return false;
    }
}
