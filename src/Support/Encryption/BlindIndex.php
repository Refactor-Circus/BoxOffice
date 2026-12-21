<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Encryption;

use RefactorCircus\BoxOffice\Exceptions\InvalidEncryptionKeyException;
use SensitiveParameter;

/**
 * A keyed blind index: HMAC-SHA256 of a secret (a gateway token) under the
 * index key, as 64 hex characters. It finds or de-duplicates a token without
 * decrypting anything, and without the key it reveals nothing.
 *
 * Resolve it from the container (built from `box-office.encryption`) or
 * through `KeyRing::blindIndex()`.
 */
final readonly class BlindIndex
{
    public function __construct(#[SensitiveParameter] private string $key)
    {
        if ($key === '') {
            throw InvalidEncryptionKeyException::emptyIndexKey();
        }
    }

    public function hash(#[SensitiveParameter] string $token): string
    {
        return hash_hmac('sha256', $token, $this->key);
    }
}
