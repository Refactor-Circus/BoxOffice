<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Support;

/**
 * The hashes an idempotent request is filed under.
 *
 * `for()` is the request key a payment, setup, capture or refund keeps for
 * life in its unique `request_key` column, so a retry after the
 * idempotency key itself has expired still finds the record it made instead
 * of making a second one. `scope()` is the idempotency-key row's `scope`:
 * the same key sent by another actor, or to another route, is another key.
 */
final class RequestKey
{
    /**
     * `sha256("{actor key}:{route name}:{idempotency key}")`.
     */
    public static function for(string $actorKey, string $routeName, string $idempotencyKey): string
    {
        return hash('sha256', $actorKey.':'.$routeName.':'.$idempotencyKey);
    }

    /**
     * `sha256("{actor key}:{route name}")`.
     */
    public static function scope(string $actorKey, string $routeName): string
    {
        return hash('sha256', $actorKey.':'.$routeName);
    }

    /**
     * A request key for a request sent without an `Idempotency-Key` (while
     * `box-office.idempotency.required` is off): random, so it never matches
     * another request and the record is simply made.
     */
    public static function random(): string
    {
        return hash('sha256', random_bytes(32));
    }

    /**
     * Whether a client's key is acceptable: 1 to 255 visible ASCII
     * characters (no spaces or control characters).
     */
    public static function isValidIdempotencyKey(string $key): bool
    {
        return preg_match('/\A[\x21-\x7E]{1,255}\z/', $key) === 1;
    }
}
