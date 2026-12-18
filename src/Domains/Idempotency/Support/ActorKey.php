<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Who sent a request, as the string idempotency keys are scoped by: a
 * model's morph class and key (`App\Models\User:42`), another
 * authenticatable's class and identifier, or `guest`.
 *
 * Every guest shares the `guest` actor, so a route open to guests should not
 * be wrapped in the idempotency middleware: BoxOffice's own routes all
 * require a signed-in caller.
 */
final class ActorKey
{
    public const string GUEST = 'guest';

    public static function of(mixed $user): string
    {
        if ($user instanceof Model) {
            return $user->getMorphClass().':'.self::stringify($user->getKey());
        }

        if ($user instanceof Authenticatable) {
            return $user::class.':'.self::stringify($user->getAuthIdentifier());
        }

        return self::GUEST;
    }

    private static function stringify(mixed $identifier): string
    {
        return is_scalar($identifier) ? (string) $identifier : '';
    }
}
