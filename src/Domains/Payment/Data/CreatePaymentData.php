<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use Illuminate\Validation\Rule;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureMethod;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\SetupFutureUsage;
use RefactorCircus\BoxOffice\Domains\Payment\Support\PaymentInputRules;
use RefactorCircus\BoxOffice\Support\Rules\ProhibitsCardData;
use RefactorCircus\Keystone\Data\Data;

/**
 * Input for CreatePaymentAction (`POST payments`): what to pay for (a
 * registered payable type and its selection), how (a stored method
 * `{"stored": "pm_..."}` or the gateway client SDK's payload
 * `{"gateway_payload": {...}}`; never card data), the capture method, whether
 * to save the method (`setup_future_usage`, with the consent notice shown
 * and, optionally, the agreement), the return URL, browser data for 3-D
 * Secure and a billing address.
 *
 * `ip_address` and `user_agent` are the caller's, set by the request after
 * validation; they are recorded with a consent.
 */
final readonly class CreatePaymentData extends Data
{
    /**
     * @param  array<array-key, mixed>  $payable
     * @param  array<array-key, mixed>  $paymentMethod
     * @param  array<array-key, mixed>|null  $browserInfo
     * @param  array<array-key, mixed>|null  $billingAddress
     * @param  array<array-key, mixed>|null  $consent
     */
    public function __construct(
        public string $payableType,
        public array $payable,
        public array $paymentMethod,
        public ?CaptureMethod $captureMethod = null,
        public SetupFutureUsage $setupFutureUsage = SetupFutureUsage::None,
        public ?Agreement $agreement = null,
        public ?string $returnUrl = null,
        public ?array $browserInfo = null,
        public ?array $billingAddress = null,
        public ?array $consent = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public static function rules(?string $payableType = null): array
    {
        return PaymentInputRules::payable($payableType) + [
            'payment_method' => ['required', 'array', new ProhibitsCardData(bankAccounts: true)],
            'payment_method.stored' => ['required_without:payment_method.gateway_payload', 'prohibits:payment_method.gateway_payload', 'string', 'max:64'],
            'payment_method.gateway_payload' => ['required_without:payment_method.stored', 'array'],
            'capture_method' => ['sometimes', 'nullable', Rule::enum(CaptureMethod::class)],
            'setup_future_usage' => ['sometimes', Rule::enum(SetupFutureUsage::class)],
            'agreement' => ['sometimes', 'nullable', Rule::enum(Agreement::class)],
        ] + PaymentInputRules::returnUrl()
            + PaymentInputRules::browserInfo()
            + PaymentInputRules::billingAddress()
            + PaymentInputRules::consent()
            + ProhibitsCardData::topLevel();
    }

    /**
     * The stored method's public id, when paying with one.
     */
    public function storedMethodId(): ?string
    {
        $stored = $this->paymentMethod['stored'] ?? null;

        return is_string($stored) && $stored !== '' ? $stored : null;
    }

    /**
     * The gateway client SDK's payload, when paying with a new method.
     *
     * @return array<string, mixed>|null
     */
    public function gatewayPayload(): ?array
    {
        $payload = $this->paymentMethod['gateway_payload'] ?? null;

        if (! is_array($payload)) {
            return null;
        }

        /** @var array<string, mixed> $payload */
        return $payload;
    }
}
