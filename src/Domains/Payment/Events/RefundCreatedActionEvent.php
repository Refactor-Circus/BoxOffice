<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A refund was requested and its answer recorded; its status says whether it succeeded, is pending at the gateway, failed or is unknown.
 */
final class RefundCreatedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public RefundModel $refund,
    ) {}
}
