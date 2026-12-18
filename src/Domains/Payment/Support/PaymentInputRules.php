<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Support;

use Illuminate\Validation\Rule;
use RefactorCircus\BoxOffice\Domains\Payable\Services\PayableRegistry;
use RefactorCircus\BoxOffice\Support\Rules\ProhibitsCardData;
use RefactorCircus\BoxOffice\Support\Rules\ReturnUrl;

/**
 * Validation rules the payment inputs share: the payable (its type must be
 * registered; its own rules apply under `payable.`), the return URL, the
 * browser data 3-D Secure needs, the billing address, the consent notice,
 * and the refusal of card data at any depth.
 */
final class PaymentInputRules
{
    /**
     * @return array<string, array<int, mixed>|mixed>
     */
    public static function payable(?string $payableType): array
    {
        $registry = app(PayableRegistry::class);

        return [
            'payable_type' => ['required', 'string', 'max:64', Rule::in($registry->types())],
            'payable' => ['present', 'array', new ProhibitsCardData],
        ] + ($payableType === null ? [] : $registry->rulesFor($payableType));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function returnUrl(): array
    {
        return ['return_url' => ['sometimes', 'nullable', 'string', 'max:1024', new ReturnUrl]];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function browserInfo(): array
    {
        return [
            'browser_info' => ['sometimes', 'nullable', 'array', new ProhibitsCardData],
            'browser_info.user_agent' => ['required_with:browser_info', 'string', 'max:1024'],
            'browser_info.accept_header' => ['required_with:browser_info', 'string', 'max:1024'],
            'browser_info.language' => ['sometimes', 'nullable', 'string', 'max:35'],
            'browser_info.color_depth' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:64'],
            'browser_info.screen_height' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'browser_info.screen_width' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'browser_info.time_zone_offset' => ['sometimes', 'nullable', 'integer', 'between:-1440,1440'],
            'browser_info.java_enabled' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function billingAddress(): array
    {
        return [
            'billing_address' => ['sometimes', 'nullable', 'array'],
            'billing_address.line1' => ['required_with:billing_address', 'string', 'max:255'],
            'billing_address.line2' => ['sometimes', 'nullable', 'string', 'max:255'],
            'billing_address.city' => ['required_with:billing_address', 'string', 'max:255'],
            'billing_address.region' => ['sometimes', 'nullable', 'string', 'max:255'],
            'billing_address.postal_code' => ['required_with:billing_address', 'string', 'max:32'],
            'billing_address.country' => ['required_with:billing_address', 'string', 'size:2'],
        ];
    }

    /**
     * The notice shown when the payer agrees to store the method.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function consent(): array
    {
        return [
            'consent' => ['sometimes', 'nullable', 'array'],
            'consent.notice_version' => ['required_with:consent', 'string', 'max:64'],
            'consent.notice_text' => ['required_with:consent', 'string', 'max:5000'],
        ];
    }
}
