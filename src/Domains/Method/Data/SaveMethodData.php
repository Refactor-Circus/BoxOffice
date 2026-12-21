<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Data;

use Illuminate\Validation\Rule;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\MethodSummary;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\Keystone\Data\Data;

/**
 * Input for SaveMethodAction: the gateway's token (stored encrypted, found
 * by its blind index), what may be shown of the method in clear, the
 * network transaction reference of its first use (encrypted; sent on later
 * merchant-initiated payments), the stored-credential agreement and the
 * billing address (encrypted).
 */
final readonly class SaveMethodData extends Data
{
    /**
     * @param  array<string, mixed>|null  $billingAddress
     */
    public function __construct(
        public string $token,
        public string $type = 'card',
        public ?string $brand = null,
        public ?string $lastFour = null,
        public ?int $expiryMonth = null,
        public ?int $expiryYear = null,
        public ?string $funding = null,
        public ?string $issuerCountry = null,
        public ?string $bankName = null,
        public ?string $accountType = null,
        public ?string $fingerprint = null,
        public bool $networkToken = false,
        public ?string $networkTransactionReference = null,
        public ?Agreement $agreement = null,
        public ?array $billingAddress = null,
        public ?string $label = null,
    ) {}

    /**
     * From a gateway's answer: its token and method summary.
     *
     * @param  array<string, mixed>|null  $billingAddress
     */
    public static function fromGateway(string $token, ?MethodSummary $method, ?string $networkTransactionReference = null, ?Agreement $agreement = null, ?array $billingAddress = null): self
    {
        $method ??= new MethodSummary;

        return new self(
            token: $token,
            type: $method->type,
            brand: $method->brand,
            lastFour: $method->lastFour,
            expiryMonth: $method->expiryMonth,
            expiryYear: $method->expiryYear,
            funding: $method->funding,
            issuerCountry: $method->issuerCountry,
            bankName: $method->bankName,
            accountType: $method->accountType,
            fingerprint: $method->fingerprint,
            networkToken: $method->networkToken,
            networkTransactionReference: $networkTransactionReference,
            agreement: $agreement,
            billingAddress: $billingAddress,
        );
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:4096'],
            'type' => ['sometimes', 'string', 'max:64'],
            'brand' => ['sometimes', 'nullable', 'string', 'max:32'],
            'last_four' => ['sometimes', 'nullable', 'string', 'size:4'],
            'expiry_month' => ['sometimes', 'nullable', 'integer', 'between:1,12'],
            'expiry_year' => ['sometimes', 'nullable', 'integer', 'between:2000,2200'],
            'funding' => ['sometimes', 'nullable', 'string', 'max:32'],
            'issuer_country' => ['sometimes', 'nullable', 'string', 'size:2'],
            'bank_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'account_type' => ['sometimes', 'nullable', 'string', 'max:32'],
            'fingerprint' => ['sometimes', 'nullable', 'string', 'max:255'],
            'network_token' => ['sometimes', 'boolean'],
            'network_transaction_reference' => ['sometimes', 'nullable', 'string', 'max:255'],
            'agreement' => ['sometimes', 'nullable', Rule::enum(Agreement::class)],
            'billing_address' => ['sometimes', 'nullable', 'array'],
            'label' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
