<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payer\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The CustomerModel `retrieved` Eloquent event.
 */
final class CustomerRetrievedEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public CustomerModel $customer) {}

    public function model(): Model
    {
        return $this->customer;
    }

    public function hook(): string
    {
        return 'retrieved';
    }
}
