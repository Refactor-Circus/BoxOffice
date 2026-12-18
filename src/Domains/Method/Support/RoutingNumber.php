<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A US bank routing number (ABA routing transit number): nine digits, a
 * Federal Reserve prefix (00 to 12, 21 to 32, 61 to 72, or 80), and the ABA
 * checksum `3(d1 + d4 + d7) + 7(d2 + d5 + d8) + (d3 + d6 + d9)` divisible
 * by 10. Spaces, dots and dashes are ignored.
 *
 * As a validation rule its message never repeats the value.
 */
final class RoutingNumber implements ValidationRule
{
    /**
     * The routing number's digits, without separators.
     */
    public static function normalise(string $value): string
    {
        return (string) preg_replace('/[\s.\-]/', '', $value);
    }

    public static function isValid(string $value): bool
    {
        $digits = self::normalise($value);

        if (preg_match('/^\d{9}$/', $digits) !== 1) {
            return false;
        }

        $prefix = (int) substr($digits, 0, 2);
        $knownPrefix = $prefix <= 12 || ($prefix >= 21 && $prefix <= 32) || ($prefix >= 61 && $prefix <= 72) || $prefix === 80;

        if (! $knownPrefix) {
            return false;
        }

        $d = array_map(intval(...), str_split($digits));
        $sum = 3 * ($d[0] + $d[3] + $d[6]) + 7 * ($d[1] + $d[4] + $d[7]) + ($d[2] + $d[5] + $d[8]);

        return $sum % 10 === 0;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('The :attribute is not a valid US routing number.');
        }
    }
}
