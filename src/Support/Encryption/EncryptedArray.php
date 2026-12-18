<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Encryption;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * An encrypted JSON column under BoxOffice's own key ring (see `KeyRing`):
 * an array in PHP, encrypted JSON at rest.
 *
 * @implements CastsAttributes<array<array-key, mixed>|null, array<array-key, mixed>|null>
 */
final class EncryptedArray implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return array<array-key, mixed>|null
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if (! is_string($value)) {
            return null;
        }

        $decoded = json_decode(app(KeyRing::class)->encrypter()->decryptString($value), true, 512, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<array-key, mixed>|null  $value
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return app(KeyRing::class)->encrypter()->encryptString(json_encode($value, JSON_THROW_ON_ERROR));
    }
}
