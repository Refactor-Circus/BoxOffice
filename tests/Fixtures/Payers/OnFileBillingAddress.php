<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Fixtures\Payers;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\BillingAddress;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\BillingAddressResolver;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;

/**
 * A host resolver with one address on file for every payer.
 */
final class OnFileBillingAddress implements BillingAddressResolver
{
    public function onFile(Payer $payer): BillingAddress
    {
        return new BillingAddress('1 Main Street', 'Springfield', '12345', 'US');
    }
}
