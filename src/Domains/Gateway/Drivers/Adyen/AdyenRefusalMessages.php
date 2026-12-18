<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen;

use Illuminate\Contracts\Translation\Translator;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RefusalMessages;

/**
 * Shopper-safe messages for Adyen's refusal reason codes, from
 * `box-office::adyen.refusals.*` (publish the lang files to change them).
 *
 * Only reasons the shopper can act on get their own message (an expired
 * card, a wrong security code, not enough funds). Fraud, risk, blocked-card
 * and other ambiguous codes, and any code not listed, fall back to the
 * generic message: telling a shopper why a risk check failed helps the
 * wrong people.
 */
final readonly class AdyenRefusalMessages implements RefusalMessages
{
    /**
     * Refusal reason code => message key.
     *
     * @var array<int, string>
     */
    public const array CODES = [
        4 => 'issuer_unavailable',
        6 => 'expired_card',
        7 => 'invalid_amount',
        8 => 'invalid_card',
        9 => 'issuer_unavailable',
        10 => 'not_supported',
        11 => 'authentication_failed',
        12 => 'insufficient_funds',
        15 => 'cancelled',
        16 => 'cancelled',
        17 => 'invalid_pin',
        18 => 'pin_tries_exceeded',
        23 => 'not_supported',
        24 => 'cvc_declined',
        25 => 'not_supported',
        28 => 'limit_exceeded',
        29 => 'limit_exceeded',
        32 => 'address_mismatch',
        38 => 'authentication_failed',
        42 => 'authentication_failed',
    ];

    public function __construct(private Translator $translator) {}

    /**
     * The message key for a code: its own, or `generic`.
     */
    public static function keyFor(?string $code): string
    {
        if ($code === null || ! ctype_digit($code)) {
            return 'generic';
        }

        return self::CODES[(int) $code] ?? 'generic';
    }

    public function message(?string $code): string
    {
        $key = 'box-office::adyen.refusals.'.self::keyFor($code);
        $message = $this->translator->get($key);

        if (is_string($message) && $message !== $key) {
            return $message;
        }

        $generic = $this->translator->get('box-office::adyen.refusals.generic');

        return is_string($generic) ? $generic : 'The payment was declined.';
    }
}
