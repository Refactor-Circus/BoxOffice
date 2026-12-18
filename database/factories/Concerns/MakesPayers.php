<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Database\Factories\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use RefactorCircus\BoxOffice\Domains\Payer\Support\PayerTypes;
use ReflectionMethod;

/**
 * Payers for BoxOffice's factories: a new user of the app's auth user model
 * (`auth.providers.users.model`), made through its own factory, unless a
 * test names one with `forPayer()`. The user is only made when no payer was
 * given.
 */
trait MakesPayers
{
    /**
     * Records that belong to this payer, stored under its alias from
     * `box-office.payers`.
     */
    public function forPayer(Model $payer): static
    {
        return $this->state([
            'payer_type' => PayerTypes::aliasFor($payer),
            'payer_id' => (string) $payer->getKey(),
        ]);
    }

    /**
     * Lazy `payer_type` and `payer_id` attributes for a new user.
     *
     * @return array{payer_type: Closure(): string, payer_id: Closure(): string}
     */
    protected static function newPayer(): array
    {
        return [
            'payer_type' => static fn (): string => PayerTypes::aliasFor(new (self::payerClass())),
            'payer_id' => static function (): string {
                // The model's own factory(), so a newFactory() or #[UseFactory] applies.
                $factory = (new ReflectionMethod(self::payerClass(), 'factory'))->invoke(null);
                $payer = $factory instanceof Factory ? $factory->create() : null;

                if (! $payer instanceof Model) {
                    throw new LogicException('The auth user model\'s factory did not create a model.');
                }

                return (string) $payer->getKey();
            },
        ];
    }

    /**
     * @return class-string<Model>
     */
    private static function payerClass(): string
    {
        $class = config('auth.providers.users.model');

        if (! is_string($class) || ! is_subclass_of($class, Model::class) || ! method_exists($class, 'factory')) {
            throw new LogicException('BoxOffice factories make payers with the auth user model\'s factory; give them one with forPayer().');
        }

        return $class;
    }
}
