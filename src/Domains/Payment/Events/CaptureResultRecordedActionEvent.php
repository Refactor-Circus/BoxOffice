<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\ResultOutcome;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A capture outcome was recorded: applied (the capture and the payment's totals moved), repeated, or ignored as out of order.
 */
final class CaptureResultRecordedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public CaptureModel $capture,
        public ResultOutcome $outcome,
    ) {}
}
