<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `RecordConsentAction` threw after it announced
 * `ConsentRecordingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class ConsentRecordingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $payerType,
        public string $payerId,
        public Agreement $agreement,
        public string $source,
    ) {}
}
