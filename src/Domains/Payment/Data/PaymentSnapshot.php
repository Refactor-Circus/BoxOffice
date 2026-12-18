<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use RefactorCircus\BoxOffice\Domains\Payment\Enums\Initiator;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * What payment events carry (AC 70): public ids, the payable type, the
 * method type, the amount as Money, the status before and after, the
 * gateway and the initiator. Never an email, an address, a token or a
 * gateway payload. Look the payment up by `id` (its public id) for more.
 */
final readonly class PaymentSnapshot
{
    public function __construct(
        public string $id,
        public string $merchantReference,
        public string $payableType,
        public ?string $methodType,
        public ?string $methodId,
        public Money $amount,
        public ?PaymentStatus $statusBefore,
        public PaymentStatus $status,
        public string $gateway,
        public Initiator $initiator,
        public ?string $failureCode = null,
    ) {}

    public static function of(PaymentModel $payment, ?PaymentStatus $statusBefore = null): self
    {
        return new self(
            id: $payment->public_id,
            merchantReference: $payment->merchant_reference,
            payableType: $payment->payable_type,
            methodType: $payment->method_type,
            methodId: $payment->method_id === null ? null : $payment->method?->public_id,
            amount: $payment->money(),
            statusBefore: $statusBefore,
            status: $payment->status,
            gateway: $payment->gateway,
            initiator: $payment->initiator,
            failureCode: $payment->failure_code,
        );
    }
}
