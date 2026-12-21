<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\ResultOutcome;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;

/**
 * What `RecordPaymentResultAction` did: the payment as it now is, whether
 * the result was applied, and the status it had before.
 */
final readonly class RecordedPaymentResult
{
    public function __construct(
        public PaymentModel $payment,
        public ResultOutcome $outcome,
        public PaymentStatus $previous,
    ) {}

    public function applied(): bool
    {
        return $this->outcome === ResultOutcome::Applied;
    }
}
