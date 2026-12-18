<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Encryption;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * An encrypted string column under BoxOffice's own key ring (see
 * `KeyRing`), rather than Laravel's `encrypted` cast, which uses only the
 * app key. Reads try the current key, then the previous ones; writes use the
 * current key.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
final class Encrypted implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return app(KeyRing::class)->encrypter()->decryptString(self::stringValue($key, $value));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return app(KeyRing::class)->encrypter()->encryptString(self::stringValue($key, $value));
    }

    private static function stringValue(string $key, mixed $value): string
    {
        if (! is_scalar($value)) {
            throw new InvalidArgumentException(sprintf('The encrypted column [%s] holds a string, not [%s].', $key, get_debug_type($value)));
        }

        return (string) $value;
    }
}
