<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Contracts;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewaySession;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\PaymentRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;

/**
 * A gateway that can open a client session for a payment (Adyen
 * `/sessions`, a Stripe client secret); its outcome arrives by webhook.
 */
interface CreatesSessions
{
    /**
     * @throws GatewayUnavailableException when the session could not be created
     */
    public function createSession(PaymentRequest $request, string $idempotencyKey): GatewaySession;
}
