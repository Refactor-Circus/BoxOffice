<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Contracts;

use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;

/**
 * A gateway that can disable a stored method's token, so it can never be
 * charged again. Disabling a token the gateway no longer has succeeds.
 */
interface DisablesTokens
{
    /**
     * @throws GatewayUnavailableException when the token could not be disabled
     */
    public function disableToken(string $token, string $customerReference): void;
}
