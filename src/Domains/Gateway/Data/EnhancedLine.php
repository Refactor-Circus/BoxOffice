<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Data;

use RefactorCircus\BoxOffice\Support\Money;

/**
 * One line of level 3 card data: what was bought, how many, and the line's
 * total. The unit price a gateway needs is `total / quantity`, so a line
 * whose total does not divide evenly is not a whole number of minor units.
 */
final readonly class EnhancedLine
{
    public function __construct(
        public string $description,
        public int $quantity,
        public Money $total,
        public ?string $productCode = null,
        public ?string $commodityCode = null,
        public ?string $unitOfMeasure = null,
        public ?Money $discount = null,
    ) {}

    /**
     * Whether the unit price is a whole number of minor units.
     */
    public function hasWholeUnitPrice(): bool
    {
        return $this->quantity > 0 && $this->total->minor % $this->quantity === 0;
    }

    /**
     * The unit price in minor units, or null when it is not whole.
     */
    public function unitPrice(): ?int
    {
        return $this->hasWholeUnitPrice() ? intdiv($this->total->minor, $this->quantity) : null;
    }
}
