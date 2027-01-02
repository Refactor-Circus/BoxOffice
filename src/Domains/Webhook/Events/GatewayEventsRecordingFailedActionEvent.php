<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `RecordGatewayEventsAction` threw after it announced
 * `GatewayEventsRecordingActionEvent`. Carries what that event does, plus
 * the exception, which still reaches the caller.
 */
final class GatewayEventsRecordingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $gateway,
        public int $count,
    ) {}
}
