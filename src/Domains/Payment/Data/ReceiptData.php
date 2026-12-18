<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use DateTimeImmutable;
use RefactorCircus\BoxOffice\Domains\Payable\Contracts\Payable;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * A receipt, for the host to render and send (D-12): the amounts, the lines
 * as the payable presents them, the method's brand and last four, and the
 * gateway's reference. No email, address or token. `for()` builds it
 * from a payment as it now is, its lines presented by its payable.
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

    public static function for(PaymentModel $payment, Payable $payable): self
    {
        $lines = [];

        foreach ($payment->lines()->orderBy('id')->get() as $line) {
            $lines[] = [
                'key' => $line->payable_key,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'amount' => $line->money()->toArray(),
                ...$payable->present($line),
            ];
        }

        $summary = $payment->method_summary ?? [];
        $string = static fn (string $key): ?string => is_string($summary[$key] ?? null) ? $summary[$key] : null;

        return new self(
            paymentId: $payment->public_id,
            merchantReference: $payment->merchant_reference,
            payableType: $payment->payable_type,
            amount: $payment->money(),
            amountCaptured: Money::of($payment->amount_captured_minor, $payment->currency()),
            lines: $lines,
            methodType: $payment->method_type,
            methodBrand: $string('brand'),
            methodLastFour: $string('last_four'),
            reference: $payment->reference,
            paidAt: $payment->succeeded_at?->toDateTimeImmutable(),
        );
    }
}
