<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Data;

/**
 * What a gateway can do beyond its capability interfaces: several partial
 * captures of one authorisation, partial refunds, cancelling a payment
 * that is still processing, and reporting network tokens.
 *
 * `withheld` lists capability interfaces the driver implements but must
 * not be asked for (a fake gateway configured without one, a merchant
 * account where the feature is off). `GatewayManager::supports()` honours
 * it.
 */
final readonly class GatewayCapabilities
{
    /**
     * @param  list<class-string>  $withheld
     */
    public function __construct(
        public bool $multipleCaptures = false,
        public bool $partialCaptures = true,
        public bool $partialRefunds = true,
        public bool $cancelsProcessing = false,
        public bool $networkTokens = false,
        public array $withheld = [],
    ) {}

    /**
     * Whether a capability interface the driver implements is withheld.
     *
     * @param  class-string  $capability
     */
    public function withholds(string $capability): bool
    {
        return in_array($capability, $this->withheld, true);
    }

    /**
     * A copy that withholds more capabilities.
     *
     * @param  class-string  ...$capabilities
     */
    public function withholding(string ...$capabilities): self
    {
        return new self(
            $this->multipleCaptures,
            $this->partialCaptures,
            $this->partialRefunds,
            $this->cancelsProcessing,
            $this->networkTokens,
            array_values(array_unique([...$this->withheld, ...$capabilities])),
        );
    }
}
