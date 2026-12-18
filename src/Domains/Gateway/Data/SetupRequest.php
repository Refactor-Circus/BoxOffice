<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Data;

use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Support\Currency;

/**
 * Storing a payment method without charging it (Adyen: a zero-amount
 * authorisation that stores the method; Stripe: a SetupIntent). The
 * method comes from the gateway client SDK's payload, never raw card data.
 */
final readonly class SetupRequest
{
    /**
     * @param  array<string, mixed>  $methodPayload
     * @param  array<string, scalar|null>  $metadata
     */
    public function __construct(
        public string $merchantReference,
        public string $customerReference,
        public Currency $currency,
        public array $methodPayload,
        public Agreement $agreement = Agreement::CardOnFile,
        public ?string $returnUrl = null,
        public ?BrowserInfo $browserInfo = null,
        public ?BillingAddress $billingAddress = null,
        public ?string $email = null,
        public string $channel = 'web',
        public ?string $origin = null,
        public ?string $ipAddress = null,
        public array $metadata = [],
    ) {}
}
