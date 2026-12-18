<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payer\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * The payer types, by alias, from `box-office.payers`. Empty means the auth
 * user model (`auth.providers.users.model`) under the alias `user`. A model
 * class that is not listed is stored under its morph class.
 */
final class PayerTypes
{
    /**
     * @return array<string, class-string<Model>>
     */
    public static function aliases(): array
    {
        $payers = config('box-office.payers');

        if (! is_array($payers) || $payers === []) {
            $payers = ['user' => config('auth.providers.users.model')];
        }

        $aliases = [];

        foreach ($payers as $alias => $class) {
            if (is_string($alias) && is_string($class) && is_subclass_of($class, Model::class)) {
                $aliases[$alias] = $class;
            }
        }

        return $aliases;
    }

    /**
     * The alias a model's payer records are stored under.
     */
    public static function aliasFor(Model $model): string
    {
        $alias = array_search($model::class, self::aliases(), true);

        return is_string($alias) ? $alias : $model->getMorphClass();
    }

    /**
     * The model class of an alias, or null when it is not a payer type.
     *
     * @return class-string<Model>|null
     */
    public static function classFor(string $alias): ?string
    {
        return self::aliases()[$alias] ?? null;
    }
}
