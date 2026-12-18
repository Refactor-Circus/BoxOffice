<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Data;

/**
 * The displayable, non-sensitive facts a gateway reports about a payment
 * method: never a card or account number. Drivers fill it from an
 * allow-list of their response's fields.
 *
 * `type` is `card`, `bank_account` or a driver type such as `sepa_debit`.
 * `fingerprint` identifies the same card or account across tokens, where
 * the gateway offers one.
 */
final readonly class MethodSummary
{
    public function __construct(
        public string $type = 'card',
        public ?string $brand = null,
        public ?string $lastFour = null,
        public ?int $expiryMonth = null,
        public ?int $expiryYear = null,
        public ?string $funding = null,
        public ?string $fingerprint = null,
        public bool $networkToken = false,
        public ?string $issuerCountry = null,
        public ?string $bankName = null,
        public ?string $accountType = null,
    ) {}

    /**
     * @return array{type: string, brand: string|null, last_four: string|null, expiry_month: int|null, expiry_year: int|null, funding: string|null, fingerprint: string|null, network_token: bool, issuer_country: string|null, bank_name: string|null, account_type: string|null}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'brand' => $this->brand,
            'last_four' => $this->lastFour,
            'expiry_month' => $this->expiryMonth,
            'expiry_year' => $this->expiryYear,
            'funding' => $this->funding,
            'fingerprint' => $this->fingerprint,
            'network_token' => $this->networkToken,
            'issuer_country' => $this->issuerCountry,
            'bank_name' => $this->bankName,
            'account_type' => $this->accountType,
        ];
    }
}
