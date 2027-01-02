<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `RotateEncryptionAction` threw after it announced
 * `EncryptionRotatingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class EncryptionRotatingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public int $chunk,
    ) {}
}
