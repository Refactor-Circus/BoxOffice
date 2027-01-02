<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Events;

use Carbon\CarbonInterface;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ExpireFollowUpLeasesAction` threw after it announced
 * `FollowUpLeasesExpiringActionEvent`. Carries what that event does, plus
 * the exception, which still reaches the caller.
 */
final class FollowUpLeasesExpiringFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public CarbonInterface $now,
    ) {}
}
