<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A payment was disputed (a chargeback or an inquiry). Dispatched by RecordDisputeAction after commit.
 */
final class DisputeOpenedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public DisputeModel $dispute,
        public PaymentSnapshot $payment,
    ) {}
}
