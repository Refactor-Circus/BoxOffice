<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payer\Contracts;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayScope;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;

/**
 * How a payer is named at a gateway (Adyen's `shopperReference`), when
 * `box-office.customers.reference` names a class instead of `ulid`. The
 * reference must be unique per gateway scope, stable for the payer, and
 * never personal data (no email, no name).
 */
interface CustomerReferences
{
    public function referenceFor(Payer $payer, GatewayScope $scope): string;
}
