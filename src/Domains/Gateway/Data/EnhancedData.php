<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Data;

use DateTimeInterface;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * Level 2 and 3 card data (commercial and purchasing cards), which can
 * lower interchange: the customer's reference, tax, freight and duty, the
 * destination, and the lines. A payable supplies it; a driver sends what
 * its gateway accepts and leaves the whole block out when it cannot send
 * it accurately.
 */
final readonly class EnhancedData
{
    /**
     * @param  list<EnhancedLine>  $lines
     */
    public function __construct(
        public ?string $customerReference = null,
        public ?Money $tax = null,
        public ?Money $freight = null,
        public ?Money $duty = null,
        public ?string $destinationPostalCode = null,
        public ?string $destinationCountry = null,
        public ?string $destinationRegion = null,
        public ?string $shipFromPostalCode = null,
        public ?DateTimeInterface $orderDate = null,
        public array $lines = [],
    ) {}

    /**
     * Whether every line's unit price is a whole number of minor units.
     */
    public function hasWholeUnitPrices(): bool
    {
        foreach ($this->lines as $line) {
            if (! $line->hasWholeUnitPrice()) {
                return false;
            }
        }

        return true;
    }
}
