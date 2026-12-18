<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Data;

use RefactorCircus\BoxOffice\Domains\Gateway\Enums\OperationStatus;

/**
 * A gateway's answer to a capture, cancel or refund: its status and the
 * gateway's id for the operation. Gateways that confirm operations by
 * webhook (Adyen) answer `pending`.
 */
final readonly class OperationResult
{
    public function __construct(
        public OperationStatus $status,
        public ?string $reference = null,
        public ?string $failureCode = null,
        public ?int $httpStatus = null,
    ) {}

    public static function pending(?string $reference = null): self
    {
        return new self(OperationStatus::Pending, $reference);
    }

    public static function succeeded(?string $reference = null): self
    {
        return new self(OperationStatus::Succeeded, $reference);
    }

    public static function failed(?string $failureCode = null, ?string $reference = null, ?int $httpStatus = null): self
    {
        return new self(OperationStatus::Failed, $reference, $failureCode, $httpStatus);
    }

    public static function unknown(?string $failureCode = null, ?int $httpStatus = null): self
    {
        return new self(OperationStatus::Unknown, null, $failureCode, $httpStatus);
    }
}
