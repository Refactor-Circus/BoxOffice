<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\OperationResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\OperationStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureStatus;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * A capture's outcome to record through `RecordCaptureResultAction`, from
 * the gateway's synchronous answer (`fromOperation()`) or a webhook.
 *
 * `reference` is the gateway's id for the capture: it finds the capture
 * again, and a capture the package never requested is recorded as
 * `origin: external` under it. `amount` (ISO 4217 minor units of the
 * payment's currency) is read only for such an external capture; `final`
 * says the gateway closed the authorisation with it.
 */
final readonly class CaptureResult
{
    public function __construct(
        public CaptureStatus $status,
        public ?string $reference = null,
        public ?string $failureCode = null,
        public ?Money $amount = null,
        public bool $final = false,
    ) {}

    public static function fromOperation(OperationResult $result): self
    {
        return new self(
            status: match ($result->status) {
                OperationStatus::Pending => CaptureStatus::Pending,
                OperationStatus::Succeeded => CaptureStatus::Succeeded,
                OperationStatus::Failed => CaptureStatus::Failed,
                OperationStatus::Unknown => CaptureStatus::Unknown,
            },
            reference: $result->reference,
            failureCode: $result->status === OperationStatus::Failed ? ($result->failureCode ?? 'refused') : $result->failureCode,
        );
    }

    public static function succeeded(?string $reference = null, ?Money $amount = null, bool $final = false): self
    {
        return new self(CaptureStatus::Succeeded, $reference, amount: $amount, final: $final);
    }

    public static function failed(string $failureCode, ?string $reference = null, ?Money $amount = null): self
    {
        return new self(CaptureStatus::Failed, $reference, $failureCode, $amount);
    }

    public static function unknown(?string $failureCode = null): self
    {
        return new self(CaptureStatus::Unknown, failureCode: $failureCode);
    }
}
