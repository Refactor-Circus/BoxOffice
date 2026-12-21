<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Data;

/**
 * Where a payment, method or customer was made: the configured gateway
 * name, the account at that gateway (Adyen's merchant account; empty for
 * gateways without one) and the environment (`test` or `live`). A stored
 * method is only ever used in the scope it was made in.
 */
final readonly class GatewayScope
{
    public function __construct(
        public string $gateway,
        public string $account,
        public string $environment,
    ) {}

    public function equals(self $other): bool
    {
        return $this->gateway === $other->gateway
            && $this->account === $other->account
            && $this->environment === $other->environment;
    }

    public function isLive(): bool
    {
        return $this->environment === 'live';
    }

    /**
     * @return array{gateway: string, merchant_account: string, environment: string}
     */
    public function toArray(): array
    {
        return ['gateway' => $this->gateway, 'merchant_account' => $this->account, 'environment' => $this->environment];
    }
}
