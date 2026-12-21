<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen;

/**
 * Adyen's webhook HMAC signatures: base64 HMAC-SHA256 with the hex key
 * decoded to bytes, compared in constant time against every key given
 * (current, then previous during a rotation).
 *
 * Standard notifications sign each item over
 * `pspReference:originalReference:merchantAccountCode:merchantReference:value:currency:eventCode:success`
 * (missing fields as empty strings), the result in
 * `additionalData.hmacSignature`. Other webhooks (token lifecycle) sign the
 * raw body, the result in the `hmacsignature` header.
 */
final class AdyenSignature
{
    /**
     * @param  array<array-key, mixed>  $item
     */
    public static function signingString(array $item): string
    {
        $amount = is_array($item['amount'] ?? null) ? $item['amount'] : [];

        return implode(':', [
            self::text($item['pspReference'] ?? null),
            self::text($item['originalReference'] ?? null),
            self::text($item['merchantAccountCode'] ?? null),
            self::text($item['merchantReference'] ?? null),
            self::text($amount['value'] ?? null),
            self::text($amount['currency'] ?? null),
            self::text($item['eventCode'] ?? null),
            self::text($item['success'] ?? null),
        ]);
    }

    /**
     * The base64 signature of a payload, or null when the key is not hex.
     */
    public static function sign(string $payload, string $hexKey): ?string
    {
        if ($hexKey === '' || strlen($hexKey) % 2 !== 0 || ! ctype_xdigit($hexKey)) {
            return null;
        }

        return base64_encode(hash_hmac('sha256', $payload, (string) hex2bin($hexKey), true));
    }

    /**
     * Whether a Standard notification item carries a valid signature.
     *
     * @param  array<array-key, mixed>  $item
     * @param  list<string>  $hexKeys
     */
    public static function verifyItem(array $item, array $hexKeys): bool
    {
        $additionalData = is_array($item['additionalData'] ?? null) ? $item['additionalData'] : [];
        $signature = $additionalData['hmacSignature'] ?? null;

        return is_string($signature) && self::matches(self::signingString($item), $signature, $hexKeys);
    }

    /**
     * Whether a raw body matches a header signature.
     *
     * @param  list<string>  $hexKeys
     */
    public static function verifyBody(string $body, ?string $signature, array $hexKeys): bool
    {
        return is_string($signature) && $signature !== '' && self::matches($body, $signature, $hexKeys);
    }

    /**
     * @param  list<string>  $hexKeys
     */
    private static function matches(string $payload, string $signature, array $hexKeys): bool
    {
        foreach ($hexKeys as $key) {
            $expected = self::sign($payload, $key);

            if ($expected !== null && hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            default => '',
        };
    }
}
