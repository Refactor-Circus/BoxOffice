<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Support;

use JsonException;

/**
 * What one idempotent request asked for, as a 64-character hex digest:
 * `HMAC-SHA256(secret, canonical JSON of [method, route, route parameters,
 * body])`. A retry with the same `Idempotency-Key` must carry the same
 * fingerprint, else it is a different request reusing the key.
 *
 * Canonical JSON sorts every object's keys (recursively), keeps lists in
 * their order, has no whitespace, and leaves unicode and slashes unescaped,
 * so the same request in any key order or JSON spelling has one
 * fingerprint. The secret is the application key unless one is given, so a
 * fingerprint leaks nothing about the body it was made from.
 */
final class Fingerprint
{
    /**
     * @param  array<array-key, mixed>  $parameters  The route parameters as the URL gave them.
     * @param  array<array-key, mixed>  $body
     */
    public static function of(string $method, string $routeName, array $parameters, array $body, ?string $secret = null): string
    {
        $payload = self::canonical([strtoupper($method), $routeName, $parameters, $body]);

        return hash_hmac('sha256', $payload, $secret ?? self::applicationKey());
    }

    /**
     * The canonical JSON of a value: object keys sorted at every depth,
     * lists in order, no whitespace, unicode and slashes unescaped.
     *
     * @throws JsonException when the value cannot be encoded (invalid UTF-8)
     */
    public static function canonical(mixed $value): string
    {
        return json_encode(self::normalise($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    private static function normalise(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(self::normalise(...), $value);
        }

        ksort($value, SORT_STRING);

        return (object) array_map(self::normalise(...), $value);
    }

    /**
     * The application key, decoded when it is written `base64:...`.
     */
    private static function applicationKey(): string
    {
        $key = config('app.key');
        $key = is_string($key) ? $key : '';

        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);

            return $decoded === false ? $key : $decoded;
        }

        return $key;
    }
}
