<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payable\Data;

use InvalidArgumentException;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * One line of a prepared payable: its key (an invoice number, a cart
 * line's id; claimed while the payment holds it, at most 128 characters), a
 * description, the quantity, the line's amount and free-form meta.
 */
final readonly class PayableLine
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $key,
        public Money $amount,
        public ?string $description = null,
        public int $quantity = 1,
        public array $meta = [],
    ) {
        if ($key === '' || strlen($key) > 128) {
            throw new InvalidArgumentException('A payable line key must be 1 to 128 characters.');
        }

        if ($quantity < 1) {
            throw new InvalidArgumentException('A payable line quantity must be at least 1.');
        }

        if ($amount->isNegative()) {
            throw new InvalidArgumentException('A payable line amount cannot be negative.');
        }
    }
}
