<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;

/**
 * Who may void a payment, asked after the payment policy's `cancel`
 * (AC 29). Bind your own through `box-office.resolvers.cancel_authorizer`
 * to narrow it, for example to keep payers from voiding an order that is
 * already being packed. It is asked on every cancel route and tool call.
 */
interface CancelAuthorizer
{
    public function allows(Authenticatable $actor, PaymentModel $payment): bool;
}
