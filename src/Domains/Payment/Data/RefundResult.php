<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\OperationResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\OperationStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\RefundStatus;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * A refund's outcome to record through `RecordRefundResultAction`, from the
 * gateway's synchronous answer (`fromOperation()`) or a webhook.
 *
 * `reference` is the gateway's id for the refund: it finds the refund
 * again, and a refund the package never requested is recorded as
 * `origin: external` under it, for `amount` (ISO 4217 minor units of the
 * payment's currency) and `reason`. A `failed` result for a refund that
 * had succeeded is a reversal (the gateway gave the money back to the
 * merchant).
 */
final readonly class RefundResult
{
    public function __construct(
        public RefundStatus $status,
        public ?string $reference = null,
        public ?string $failureCode = null,
        public ?Money $amount = null,
        public ?string $reason = null,
    ) {}

    public static function fromOperation(OperationResult $result): self
    {
        return new self(
            status: match ($result->status) {
                OperationStatus::Pending => RefundStatus::Pending,
                OperationStatus::Succeeded => RefundStatus::Succeeded,
                OperationStatus::Failed => RefundStatus::Failed,
                OperationStatus::Unknown => RefundStatus::Unknown,
            },
            reference: $result->reference,
            failureCode: $result->status === OperationStatus::Failed ? ($result->failureCode ?? 'refused') : $result->failureCode,
        );
    }

    public static function succeeded(?string $reference = null, ?Money $amount = null, ?string $reason = null): self
    {
        return new self(RefundStatus::Succeeded, $reference, amount: $amount, reason: $reason);
    }

    public static function failed(string $failureCode, ?string $reference = null, ?Money $amount = null): self
    {
        return new self(RefundStatus::Failed, $reference, $failureCode, $amount);
    }

    public static function canceled(?string $reference = null): self
    {
        return new self(RefundStatus::Canceled, $reference);
    }

    public static function unknown(?string $failureCode = null): self
    {
        return new self(RefundStatus::Unknown, failureCode: $failureCode);
    }
}
