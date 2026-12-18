<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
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
     * Whether the user is the payer a record belongs to: its `payer_type`
     * and `payer_id` are the user's morph class and key.
     *
     * The payer is compared directly with the signed-in user, which covers
     * the default case of people paying for themselves. A host whose payers
     * are organizations replaces the policy (or, from v0.1's payment flow,
     * resolves the payer through its `PayerResolver`).
     */
    protected function isPayer(Model $user, Model $record): bool
    {
        $type = $record->getAttribute('payer_type');
        $id = $record->getAttribute('payer_id');

        return is_string($type) && $type === $user->getMorphClass()
            && $id !== null && (string) $id === (string) $user->getKey();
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
