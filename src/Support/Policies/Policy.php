<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\PayerResolver;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Support\Authorization\BoxOfficeAbilities;
use RefactorCircus\Keystone\Policies\Policy as KeystonePolicy;

/**
 * Shared checks of BoxOffice's bundled policies.
 *
 * Each policy is registered from `box-office.policies`, so an application
 * swaps one by pointing its model at another class there. Policies answer
 * only while `box-office.authorization.enabled` is on: with it off,
 * Keystone's `Authorizer` lets every signed-in caller through without
 * asking them, as in every suite package.
 */
abstract class Policy extends KeystonePolicy
{
    /**
     * Whether the user holds the ability configured under
     * `box-office.abilities.{key}`. A user model that is not
     * `Authenticatable` holds none.
     */
    protected function holds(Model $user, string $key): bool
    {
        return $user instanceof Authenticatable && $this->allowsAbility($user, BoxOfficeAbilities::name($key));
    }

    /**
     * Whether the user is the payer a record belongs to: the payer the
     * bound `PayerResolver` resolves for the user (by default the user
     * itself, stored under its alias from `box-office.payers`) owns it.
     */
    protected function isPayer(Model $user, Model $record): bool
    {
        $payer = $user instanceof Authenticatable ? app(PayerResolver::class)->forActor($user) : Payer::of($user);

        return $payer->owns($record);
    }

    /**
     * Whether the user may do something to the record a child belongs to,
     * as that record's registered policy answers.
     */
    protected function allowsOnParent(Model $user, string $ability, Model $parent): bool
    {
        return $user instanceof Authenticatable && $this->allowsOn($user, $ability, $parent);
    }
}
