<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Encryption;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use RefactorCircus\BoxOffice\Exceptions\InvalidEncryptionKeyException;
use SensitiveParameter;

/**
 * BoxOffice's encryption keys: the current key, the previous keys being
 * rotated out, and the blind index key.
 *
 * `box-office.encryption.key` (raw, or `base64:` encoded) is the current
 * key, with `box-office.encryption.previous_keys` behind it. Without one the
 * application key (`app.key`, `app.previous_keys`) is used. Reads try the
 * current key, then each previous one; writes always use the current key, so
 * reading a value and writing it back re-encrypts it.
 *
 * The index key is `box-office.encryption.index_key`, or one derived from the
 * current key when that is unset.
 */
final readonly class KeyRing
{
    /**
     * @param  list<string>  $previousKeys  raw keys
     */
    public function __construct(
        #[SensitiveParameter] private string $key,
        #[SensitiveParameter] private array $previousKeys = [],
        #[SensitiveParameter] private ?string $indexKey = null,
        private string $cipher = 'aes-256-cbc',
    ) {}

    /**
     * The ring as `box-office.encryption` (else the app key) configures it.
     *
     * @throws InvalidEncryptionKeyException
     */
    public static function fromConfig(Repository $config): self
    {
        $cipher = $config->get('app.cipher');
        $cipher = is_string($cipher) && $cipher !== '' ? $cipher : 'aes-256-cbc';

        $own = self::parse($config->get('box-office.encryption.key'));
        $source = $own === null ? 'app' : 'box-office.encryption';
        $key = $own ?? self::parse($config->get('app.key')) ?? throw InvalidEncryptionKeyException::missing();

        if (! Encrypter::supported($key, $cipher)) {
            throw InvalidEncryptionKeyException::unsupported($own === null ? 'app.key' : 'box-office.encryption.key', $cipher);
        }

        $previous = [];

        foreach ((array) $config->get($source === 'app' ? 'app.previous_keys' : 'box-office.encryption.previous_keys', []) as $value) {
            $parsed = self::parse($value);

            if ($parsed !== null) {
                $previous[] = $parsed;
            }
        }

        return new self($key, $previous, self::parse($config->get('box-office.encryption.index_key')), $cipher);
    }

    /**
     * The encrypter for BoxOffice's columns: encrypts with the current key,
     * decrypts with the current or any previous key.
     */
    public function encrypter(): Encrypter
    {
        return (new Encrypter($this->key, $this->cipher))->previousKeys($this->previousKeys);
    }

    /**
     * The blind index for token lookups.
     */
    public function blindIndex(): BlindIndex
    {
        return new BlindIndex($this->indexKey ?? hash_hmac('sha256', 'box-office:blind-index', $this->key, true));
    }

    /**
     * The same value encrypted under the current key. Idempotent in effect:
     * a value already under the current key stays readable either way.
     *
     * @throws DecryptException when no key on the ring can read it
     */
    public function reencrypt(string $payload): string
    {
        $encrypter = $this->encrypter();

        return $encrypter->encryptString($encrypter->decryptString($payload));
    }

    /**
     * Whether a value is encrypted under the current key, so a rotation can
     * skip it.
     */
    public function isCurrent(string $payload): bool
    {
        try {
            (new Encrypter($this->key, $this->cipher))->decryptString($payload);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }

    /**
     * A key as configured: `base64:...` decoded, anything else as given;
     * null for an empty or missing one.
     */
    private static function parse(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $value = trim($value);

        if (str_starts_with($value, 'base64:')) {
            $decoded = base64_decode(substr($value, 7), true);

            return $decoded === false || $decoded === '' ? null : $decoded;
        }

        return $value;
    }
}
