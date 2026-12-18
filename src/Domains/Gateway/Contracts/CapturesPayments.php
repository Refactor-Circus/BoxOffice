<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Contracts;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\OperationResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * A gateway that can capture an authorisation made with manual capture,
 * in full or in part. `final` says no further capture will follow, for
 * gateways that release the remainder.
 */
interface CapturesPayments
{
    /**
     * @param  string  $reference  the gateway's reference for the payment
     *
     * @throws GatewayUnavailableException when nothing was sent
     */
    public function capture(string $reference, Money $amount, bool $final, string $idempotencyKey): OperationResult;
}
