<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Exceptions;

/**
 * A configured encryption or index key is missing or unusable. The message
 * names the config key, never the key itself.
 */
final class InvalidEncryptionKeyException extends BoxOfficeException
{
    protected int $status = 500;

    public static function missing(): self
    {
        return new self('No encryption key is configured: set [box-office.encryption.key] or the application key [app.key].');
    }

    public static function unsupported(string $configKey, string $cipher): self
    {
        return new self(sprintf('The key in [%s] is not a valid key for the [%s] cipher.', $configKey, $cipher));
    }

    public static function emptyIndexKey(): self
    {
        return new self('The blind index key must not be empty.');
    }
}
