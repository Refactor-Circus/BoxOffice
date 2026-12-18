<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payer\Contracts;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\BillingAddress;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;

/**
 * The billing address on file for a payer, used when a request sends none.
 * The default has none on file, so only an address sent with the request is
 * passed to the gateway. Bind your own in
 * `box-office.resolvers.billing_address`.
 */
interface BillingAddressResolver
{
    public function onFile(Payer $payer): ?BillingAddress;
}
