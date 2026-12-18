<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * Issues needing an operator were reported (each at most once a day).
 */
final class PaymentIssuesReportedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public int $reported,
    ) {}
}
