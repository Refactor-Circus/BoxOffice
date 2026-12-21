<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentLineModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The PaymentLineModel `replicating` Eloquent event.
 */
final class PaymentLineReplicatingEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public PaymentLineModel $paymentLine) {}

    public function model(): Model
    {
        return $this->paymentLine;
    }

    public function hook(): string
    {
        return 'replicating';
    }
}
