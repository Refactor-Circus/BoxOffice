<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Support\Policies\Policy;

/**
 * Setting up a method follows the method rules: the payer's own with
 * `manage_methods`, anyone's with `manage_any_method`. `update` is
 * confirming the setup after 3-D Secure.
 */
class MethodSetupPolicy extends Policy
{
    public function view(Model $user, MethodSetupModel $methodSetup): bool
    {
        return $this->manages($user, $methodSetup);
    }

    public function create(Model $user): bool
    {
        return $this->holds($user, 'manage_methods') || $this->holds($user, 'manage_any_method');
    }

    public function update(Model $user, MethodSetupModel $methodSetup): bool
    {
        return $this->manages($user, $methodSetup);
    }

    private function manages(Model $user, MethodSetupModel $methodSetup): bool
    {
        return ($this->isPayer($user, $methodSetup) && $this->holds($user, 'manage_methods'))
            || $this->holds($user, 'manage_any_method');
    }
}
