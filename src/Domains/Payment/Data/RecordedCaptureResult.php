<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\ResultOutcome;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;

/**
 * What `RecordCaptureResultAction` did: the capture as it now is (its
 * `payment` loaded), whether the result was applied, repeated or refused as
 * out of order, and the capture's status before (null when the result
 * created it, as for an external capture).
 */
final readonly class RecordedCaptureResult
{
    public function __construct(
        public CaptureModel $capture,
        public ResultOutcome $outcome,
        public ?CaptureStatus $previous,
    ) {}

    public function applied(): bool
    {
        return $this->outcome === ResultOutcome::Applied;
    }
}
