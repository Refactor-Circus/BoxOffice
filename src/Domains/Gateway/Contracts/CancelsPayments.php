<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Contracts;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\OperationResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;

/**
 * A gateway that can void an authorisation that has not been captured.
 */
interface CancelsPayments
{
    /**
     * @param  string  $reference  the gateway's reference for the payment
     *
     * @throws GatewayUnavailableException when nothing was sent
     */
    public function cancel(string $reference, string $idempotencyKey): OperationResult;
}
