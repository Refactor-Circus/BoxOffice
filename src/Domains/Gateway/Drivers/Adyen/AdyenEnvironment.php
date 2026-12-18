<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen;

use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;

/**
 * Which Adyen Checkout endpoint to call.
 *
 * An explicit `url` wins. Otherwise live is used only when the configured
 * environment is `live` and the application runs in production, so a
 * staging copy of production config can never charge real cards; live
 * needs the account's endpoint prefix, letters, digits and dashes only.
 * Anything else calls the test endpoint.
 */
final class AdyenEnvironment
{
    public const string VERSION = 'v71';

    public const string TEST_URL = 'https://checkout-test.adyen.com/'.self::VERSION;

    public const string LIVE_URL = 'https://%s-checkout-live.adyenpayments.com/checkout/'.self::VERSION;

    public static function isLive(string $environment, bool $appInProduction): bool
    {
        return $appInProduction && strtolower($environment) === 'live';
    }

    /**
     * @throws GatewayUnavailableException
     */
    public static function baseUrl(?string $url, string $environment, ?string $liveUrlPrefix, bool $appInProduction, string $gateway = 'adyen'): string
    {
        if ($url !== null && $url !== '') {
            return rtrim($url, '/');
        }

        if (! self::isLive($environment, $appInProduction)) {
            return self::TEST_URL;
        }

        if ($liveUrlPrefix === null || preg_match('/^[a-zA-Z0-9-]+$/', $liveUrlPrefix) !== 1) {
            throw GatewayUnavailableException::misconfigured($gateway, 'the live URL prefix must be letters, digits and dashes.');
        }

        return sprintf(self::LIVE_URL, $liveUrlPrefix);
    }
}
