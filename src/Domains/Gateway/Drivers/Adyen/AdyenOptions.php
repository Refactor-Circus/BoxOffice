<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen;

use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;

/**
 * One Adyen gateway's settings, read once from its
 * `box-office.gateways.{name}` entry. `appInProduction` is whether the
 * application runs in production: live endpoints are used only then.
 */
final readonly class AdyenOptions
{
    public function __construct(
        public string $apiKey = '',
        public string $merchantAccount = '',
        public string $environment = 'test',
        public ?string $liveUrlPrefix = null,
        public ?string $url = null,
        public ?string $clientKey = null,
        public ?string $webhookHmacKey = null,
        public ?string $webhookPreviousHmacKey = null,
        public ?string $tokenWebhookHmacKey = null,
        public ?string $tokenWebhookPreviousHmacKey = null,
        public bool $sendShopperEmail = false,
        public int $connectTimeout = 5,
        public int $requestTimeout = 30,
        public bool $appInProduction = false,
        public int $retries = 2,
    ) {}

    /**
     * @param  array<string, mixed>  $config
     */
    public static function fromConfig(array $config, bool $appInProduction = false, int $retries = 2): self
    {
        $string = static fn (string $key): ?string => is_string($config[$key] ?? null) && trim($config[$key]) !== '' ? trim($config[$key]) : null;
        $timeout = is_array($config['timeout'] ?? null) ? $config['timeout'] : [];

        return new self(
            apiKey: $string('api_key') ?? '',
            merchantAccount: $string('merchant_account') ?? '',
            environment: strtolower($string('environment') ?? 'test'),
            liveUrlPrefix: $string('live_url_prefix'),
            url: $string('url'),
            clientKey: $string('client_key'),
            webhookHmacKey: $string('webhook_hmac_key'),
            webhookPreviousHmacKey: $string('webhook_previous_hmac_key'),
            tokenWebhookHmacKey: $string('token_webhook_hmac_key'),
            tokenWebhookPreviousHmacKey: $string('token_webhook_previous_hmac_key'),
            sendShopperEmail: ($config['send_shopper_email'] ?? false) === true,
            connectTimeout: is_numeric($timeout['connect'] ?? null) ? (int) $timeout['connect'] : 5,
            requestTimeout: is_numeric($timeout['request'] ?? null) ? (int) $timeout['request'] : 30,
            appInProduction: $appInProduction,
            retries: max(0, $retries),
        );
    }

    /**
     * Whether calls go to Adyen's live platform.
     */
    public function isLive(): bool
    {
        return AdyenEnvironment::isLive($this->environment, $this->appInProduction);
    }

    /**
     * `live` or `test`: where calls actually go, which webhooks must match.
     */
    public function effectiveEnvironment(): string
    {
        return $this->isLive() ? 'live' : 'test';
    }

    /**
     * @throws GatewayUnavailableException when live is asked for without a valid prefix
     */
    public function baseUrl(string $gateway = 'adyen'): string
    {
        return AdyenEnvironment::baseUrl($this->url, $this->environment, $this->liveUrlPrefix, $this->appInProduction, $gateway);
    }

    /**
     * The Standard webhook's HMAC keys, current first.
     *
     * @return list<string>
     */
    public function webhookKeys(): array
    {
        return array_values(array_filter([$this->webhookHmacKey, $this->webhookPreviousHmacKey], is_string(...)));
    }

    /**
     * The token lifecycle webhook's HMAC keys, current first.
     *
     * @return list<string>
     */
    public function tokenWebhookKeys(): array
    {
        return array_values(array_filter([$this->tokenWebhookHmacKey, $this->tokenWebhookPreviousHmacKey], is_string(...)));
    }
}
