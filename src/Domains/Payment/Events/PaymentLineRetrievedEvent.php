<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentLineModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The PaymentLineModel `retrieved` Eloquent event.
 */
final class PaymentLineRetrievedEvent implements ModelLifecycleEvent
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
        return 'retrieved';
    }
}
