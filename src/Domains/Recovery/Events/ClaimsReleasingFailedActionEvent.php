<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ReleaseClaimsAction` threw after it announced
 * `ClaimsReleasingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class ClaimsReleasingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    /**
     * @param  list<string>  $keys
     */
    public function __construct(
        public Throwable $exception,
        public string $paymentId,
        public array $keys,
        public bool $apply,
    ) {}
}
