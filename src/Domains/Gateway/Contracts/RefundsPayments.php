<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Contracts;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\OperationResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * A gateway that can refund captured funds, in full or in part.
 * `reason` is the package's (`duplicate`, `fraudulent`,
 * `requested_by_customer`, `other`); the driver maps it.
 */
interface RefundsPayments
{
    /**
     * @param  string  $reference  the gateway's reference for the payment
     *
     * @throws GatewayUnavailableException when nothing was sent
     */
    public function refund(string $reference, Money $amount, ?string $reason, string $idempotencyKey): OperationResult;
}
