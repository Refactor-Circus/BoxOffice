<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Contracts;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\SetupRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;

/**
 * A gateway that can store a payment method without charging it.
 */
interface SetsUpMethods
{
    /**
     * @throws GatewayUnavailableException when the gateway cannot be called at all
     */
    public function setup(SetupRequest $request, string $idempotencyKey): GatewayResult;
}
