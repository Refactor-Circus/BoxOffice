<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use RefactorCircus\BoxOffice\Domains\Payment\Enums\RefundStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\ResultOutcome;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;

/**
 * What `RecordRefundResultAction` did: the refund as it now is (its
 * `payment` loaded), whether the result was applied, repeated or refused as
 * out of order, and the refund's status before (null when the result
 * created it, as for an external refund).
 */
final readonly class RecordedRefundResult
{
    public function __construct(
        public RefundModel $refund,
        public ResultOutcome $outcome,
        public ?RefundStatus $previous,
    ) {}

    public function applied(): bool
    {
        return $this->outcome === ResultOutcome::Applied;
    }
}
