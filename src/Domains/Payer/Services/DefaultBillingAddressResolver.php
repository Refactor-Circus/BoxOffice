<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payer\Services;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\BillingAddress;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\BillingAddressResolver;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;

/**
 * No address on file: only an address sent with the request reaches the
 * gateway.
 */
final class DefaultBillingAddressResolver implements BillingAddressResolver
{
    public function onFile(Payer $payer): ?BillingAddress
    {
        return null;
    }
}
