<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Contracts;

use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;

/**
 * A gateway that keeps its own customer object (Stripe, Braintree), made
 * before a method can be stored for that customer. Gateways that take a
 * merchant-chosen reference instead (Adyen) leave this out.
 *
 * The package passes its own opaque customer reference (a `cus_` id, never
 * personal data) and stores the id the gateway answers with.
 */
interface CreatesCustomers
{
    /**
     * @return string the gateway's customer id
     *
     * @throws GatewayUnavailableException when the customer could not be created
     */
    public function createCustomer(string $customerReference, string $idempotencyKey): string;
}
