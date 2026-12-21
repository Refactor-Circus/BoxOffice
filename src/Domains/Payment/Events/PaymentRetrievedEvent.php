<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The PaymentModel `retrieved` Eloquent event.
 */
final class PaymentRetrievedEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public PaymentModel $payment) {}

    public function model(): Model
    {
        return $this->payment;
    }

    public function hook(): string
    {
        return 'retrieved';
    }
}
