<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuses card data at any depth of an input (PCI DSS scope, D-10): a key
 * named `card_number`, `number`, `cvc`, `cvv` or starting with `expiry`, in
 * any case and with or without separators (`cardNumber`, `expiry_month`).
 * Card details are entered only in the gateway's hosted fields, drop-in or
 * session; the server receives the gateway's payload or a stored id.
 *
 * Client-side-encrypted card fields posted through the server (Adyen's
 * `encryptedCardNumber`, `encryptedExpiryMonth`, `encryptedExpiryYear`,
 * `encryptedSecurityCode`) put the host in SAQ A-EP scope, so they are
 * refused too unless `box-office.methods.card.server_side_encrypted_fields`
 * is strictly `true`. Encrypted bank fields (`encryptedBankAccountNumber`)
 * are a bank component's output and pass.
 *
 * With `bankAccounts`, raw bank numbers are refused as well
 * (`account_number`, `routing_number`, `bank_account_number`,
 * `bank_location_id`): a method setup takes them only under its own
 * validated `bank_account` field, and only when raw entry is on.
 *
 * The message names the offending key, never its value.
 */
final class ProhibitsCardData implements ValidationRule
{
    /**
     * Keys refused outright, normalised (lower case, no separators).
     *
     * @var list<string>
     */
    public const array KEYS = ['cardnumber', 'number', 'cvc', 'cvv'];

    /**
     * Keys refused by prefix, normalised.
     */
    public const string PREFIX = 'expiry';

    /**
     * The prefix of client-side-encrypted fields, normalised.
     */
    public const string ENCRYPTED_PREFIX = 'encrypted';

    /**
     * Card keys that only exist encrypted, normalised and without the
     * prefix (`encryptedSecurityCode`).
     *
     * @var list<string>
     */
    public const array ENCRYPTED_KEYS = ['securitycode'];

    /**
     * Raw bank account keys, normalised.
     *
     * @var list<string>
     */
    public const array BANK_KEYS = ['accountnumber', 'routingnumber', 'bankaccountnumber', 'banklocationid'];

    /**
     * @param  bool  $bankAccounts  refuse raw bank numbers too
     * @param  bool|null  $encryptedCardFields  accept server-side encrypted card fields; null reads `box-office.methods.card.server_side_encrypted_fields`
     */
    public function __construct(
        private readonly bool $bankAccounts = false,
        private readonly ?bool $encryptedCardFields = null,
    ) {}

    /**
     * The same keys at the top level of a request, as `prohibited` rules.
     *
     * @return array<string, list<string>>
     */
    public static function topLevel(): array
    {
        $rules = [];

        foreach (['card_number', 'cardNumber', 'number', 'cvc', 'cvv', 'expiry', 'expiry_month', 'expiry_year', 'expiry_date', 'expiryMonth', 'expiryYear'] as $key) {
            $rules[$key] = ['prohibited'];
        }

        return $rules;
    }

    /**
     * Whether server-side encrypted card fields are accepted: only when the
     * config says so with a strict `true`.
     */
    public static function acceptsEncryptedCardFields(): bool
    {
        return config('box-office.methods.card.server_side_encrypted_fields') === true;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $encrypted = $this->encryptedCardFields ?? self::acceptsEncryptedCardFields();
        $path = self::find($value, '', $encrypted);

        if ($path !== null) {
            $fail(sprintf('The :attribute must not contain card data (%s). Card details are entered only in the gateway\'s hosted fields.', $path));

            return;
        }

        $path = $this->bankAccounts ? self::findBankKey($value) : null;

        if ($path !== null) {
            $fail(sprintf('The :attribute must not contain bank account numbers (%s). Use the gateway\'s bank account component.', $path));
        }
    }

    /**
     * The dotted path of the first card-data key in a value, or null.
     * Server-side encrypted card fields count unless accepted.
     */
    public static function find(mixed $value, string $prefix = '', bool $acceptEncrypted = false): ?string
    {
        return self::search($value, $prefix, static fn (string $key): bool => self::isCardKey($key) || (! $acceptEncrypted && self::isEncryptedCardKey($key)));
    }

    /**
     * The dotted path of the first raw bank-number key in a value, or null.
     */
    public static function findBankKey(mixed $value, string $prefix = ''): ?string
    {
        return self::search($value, $prefix, self::isBankKey(...));
    }

    /**
     * Whether a key names card data.
     */
    public static function isCardKey(string $key): bool
    {
        $normalised = self::normalise($key);

        return in_array($normalised, self::KEYS, true) || str_starts_with($normalised, self::PREFIX);
    }

    /**
     * Whether a key names a client-side-encrypted card field
     * (`encryptedCardNumber`, `encryptedSecurityCode`, ...).
     */
    public static function isEncryptedCardKey(string $key): bool
    {
        $normalised = self::normalise($key);

        if (! str_starts_with($normalised, self::ENCRYPTED_PREFIX)) {
            return false;
        }

        $field = substr($normalised, strlen(self::ENCRYPTED_PREFIX));

        return in_array($field, self::ENCRYPTED_KEYS, true) || in_array($field, self::KEYS, true) || str_starts_with($field, self::PREFIX);
    }

    /**
     * Whether a key names a raw bank account or routing number.
     */
    public static function isBankKey(string $key): bool
    {
        return in_array(self::normalise($key), self::BANK_KEYS, true);
    }

    /**
     * @param  Closure(string): bool  $matches
     */
    private static function search(mixed $value, string $prefix, Closure $matches): ?string
    {
        if (! is_array($value)) {
            return null;
        }

        foreach ($value as $key => $item) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_string($key) && $matches($key)) {
                return $path;
            }

            $found = self::search($item, $path, $matches);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    private static function normalise(string $key): string
    {
        return strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', $key));
    }
}
