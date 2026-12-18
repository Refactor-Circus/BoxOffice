<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Data;

use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureMethod;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\SetupFutureUsage;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * A payment as a driver receives it, for an authorisation or a client
 * session.
 *
 * The method is either the gateway client SDK's payload (`methodPayload`,
 * from hosted fields, drop-in or a session; never raw card data) or a
 * stored `token` with the gateway's `customerReference` it belongs to.
 * `merchantReference` is what the gateway shows and webhooks match on.
 * `email` is passed on only where the driver is configured to share it.
 */
final readonly class PaymentRequest
{
    /**
     * @param  array<string, mixed>|null  $methodPayload
     * @param  array<string, scalar|null>  $metadata
     */
    public function __construct(
        public string $merchantReference,
        public Money $amount,
        public ?array $methodPayload = null,
        public ?string $token = null,
        public ?string $customerReference = null,
        public CaptureMethod $captureMethod = CaptureMethod::Automatic,
        public SetupFutureUsage $setupFutureUsage = SetupFutureUsage::None,
        public StoredCredential $storedCredential = new StoredCredential,
        public ?string $returnUrl = null,
        public ?BrowserInfo $browserInfo = null,
        public ?BillingAddress $billingAddress = null,
        public ?string $email = null,
        public ?EnhancedData $enhancedData = null,
        public string $channel = 'web',
        public ?string $origin = null,
        public ?string $ipAddress = null,
        public array $metadata = [],
    ) {}

    /**
     * Whether the payment uses a stored method rather than a new one.
     */
    public function usesStoredMethod(): bool
    {
        return $this->token !== null;
    }

    /**
     * Whether the method should be stored for later use.
     */
    public function storesMethod(): bool
    {
        return $this->setupFutureUsage !== SetupFutureUsage::None;
    }
}
