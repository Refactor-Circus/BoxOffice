<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Support\Policies\Policy;

/**
 * Payers list, save and delete their own methods with `manage_methods`;
 * `manage_any_method` reaches other payers' methods. The bindable
 * MethodRemovalGuard may still refuse a delete.
 */
class MethodPolicy extends Policy
{
    public function viewAny(Model $user): bool
    {
        return $this->holds($user, 'manage_methods') || $this->holds($user, 'manage_any_method');
    }

    public function view(Model $user, MethodModel $method): bool
    {
        return $this->manages($user, $method);
    }

    public function create(Model $user): bool
    {
        return $this->holds($user, 'manage_methods') || $this->holds($user, 'manage_any_method');
    }

    public function update(Model $user, MethodModel $method): bool
    {
        return $this->manages($user, $method);
    }

    public function delete(Model $user, MethodModel $method): bool
    {
        return $this->manages($user, $method);
    }

    private function manages(Model $user, MethodModel $method): bool
    {
        return ($this->isPayer($user, $method) && $this->holds($user, 'manage_methods'))
            || $this->holds($user, 'manage_any_method');
    }
}
