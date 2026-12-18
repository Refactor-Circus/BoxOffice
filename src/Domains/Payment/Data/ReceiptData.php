<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use DateTimeImmutable;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * A receipt, for the host to render and send (D-12): the amounts, the lines
 * as the payable presents them, the method's brand and last four, and the
 * gateway's reference. No email, address or token.
 */
final readonly class ReceiptData
{
    /**
     * @param  list<array<string, mixed>>  $lines
     */
    public function __construct(
        public string $paymentId,
        public string $merchantReference,
        public string $payableType,
        public Money $amount,
        public Money $amountCaptured,
        public array $lines,
        public ?string $methodType,
        public ?string $methodBrand,
        public ?string $methodLastFour,
        public ?string $reference,
        public ?DateTimeImmutable $paidAt,
    ) {}
}
