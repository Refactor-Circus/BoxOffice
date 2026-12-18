<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Contracts;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;

/**
 * A gateway that can look up a payment's current state, so an `unknown`
 * payment can resolve itself. Read-only: never changes anything at the
 * gateway. Adyen's Checkout API cannot, so its driver leaves this out.
 */
interface RetrievesPayments
{
    /**
     * The payment's state, or null when the gateway has no such payment.
     *
     * @param  string  $reference  the gateway's reference, or '' when the payment never got one
     */
    public function retrieve(string $reference, string $merchantReference): ?GatewayResult;
}
