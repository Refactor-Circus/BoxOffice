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

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $path = self::find($value);

        if ($path !== null) {
            $fail(sprintf('The :attribute must not contain card data (%s). Card details are entered only in the gateway\'s hosted fields.', $path));
        }
    }

    /**
     * The dotted path of the first card-data key in a value, or null.
     */
    public static function find(mixed $value, string $prefix = ''): ?string
    {
        if (! is_array($value)) {
            return null;
        }

        foreach ($value as $key => $item) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_string($key) && self::isCardKey($key)) {
                return $path;
            }

            $found = self::find($item, $path);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Whether a key names card data.
     */
    public static function isCardKey(string $key): bool
    {
        $normalised = strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', $key));

        return in_array($normalised, self::KEYS, true) || str_starts_with($normalised, self::PREFIX);
    }
}
