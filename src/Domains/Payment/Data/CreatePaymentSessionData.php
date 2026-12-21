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
 * Input for CreatePaymentSessionAction (`POST payments/sessions`): what to
 * pay for, the capture method, whether to save the method (with the consent
 * notice), and the return URL. The shopper picks and enters the method in
 * the gateway's session; the outcome arrives by webhook.
 */
final readonly class CreatePaymentSessionData extends Data
{
    /**
     * @param  array<array-key, mixed>  $payable
     * @param  array<array-key, mixed>|null  $consent
     */
    public function __construct(
        public string $payableType,
        public array $payable,
        public ?CaptureMethod $captureMethod = null,
        public SetupFutureUsage $setupFutureUsage = SetupFutureUsage::None,
        public ?Agreement $agreement = null,
        public ?string $returnUrl = null,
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
            'capture_method' => ['sometimes', 'nullable', Rule::enum(CaptureMethod::class)],
            'setup_future_usage' => ['sometimes', Rule::enum(SetupFutureUsage::class)],
            'agreement' => ['sometimes', 'nullable', Rule::enum(Agreement::class)],
        ] + PaymentInputRules::returnUrl()
            + PaymentInputRules::consent()
            + ProhibitsCardData::topLevel();
    }
}
