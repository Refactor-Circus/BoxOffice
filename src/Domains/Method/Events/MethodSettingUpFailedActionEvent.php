<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `SetupMethodAction` threw after it announced `MethodSettingUpActionEvent`.
 * Carries what that event does, plus the exception, which still reaches the
 * caller.
 */
final class MethodSettingUpFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $payerType,
        public string $payerId,
        public string $type,
    ) {}
}
