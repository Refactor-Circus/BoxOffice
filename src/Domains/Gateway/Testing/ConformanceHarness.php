<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Testing;

use Illuminate\Http\Request;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * What a driver supplies to run `GatewayConformance` against it: the
 * gateway, a way to make its next call answer as a scenario needs, and
 * signed (and forged) notifications.
 */
interface ConformanceHarness
{
    public function gateway(): Gateway;

    /**
     * Make the gateway's next call answer as the scenario expects:
     * authorised, refused, needing an action, unknown (a 5xx), never sent (a
     * refused connection), a successful confirm, capture, cancel, refund,
     * setup, session or token disable.
     */
    public function arrange(ConformanceScenario $scenario): void;

    /**
     * A webhook request, signed as the gateway signs it, reporting that the
     * payment with this merchant reference was authorised for this amount.
     */
    public function notification(string $merchantReference, Money $amount): Request;

    /**
     * The same notification with a signature that does not verify.
     */
    public function forgedNotification(string $merchantReference, Money $amount): Request;
}
