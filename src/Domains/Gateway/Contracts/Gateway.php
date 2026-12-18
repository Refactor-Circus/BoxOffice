<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Contracts;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\ConfirmRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayCapabilities;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayScope;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\PaymentRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Support\Currency;

/**
 * A payment gateway driver. Every driver authorises, confirms and parses
 * webhooks; anything else it can do it declares by implementing a
 * capability interface (`CapturesPayments`, `RefundsPayments`, ...), so
 * the package answers `operation_not_supported` for the rest.
 *
 * Every call that may change state at the gateway takes an idempotency
 * key, which the driver sends where its gateway accepts one. A driver
 * never throws for a refusal: it answers a `GatewayResult`. It answers
 * `not_sent` (or throws `GatewayUnavailableException`) only when it is
 * certain nothing reached the gateway.
 */
interface Gateway
{
    /**
     * The configured name (`box-office.gateways.{name}`).
     */
    public function name(): string;

    /**
     * The gateway, account and environment calls are made in.
     */
    public function scope(): GatewayScope;

    public function capabilities(): GatewayCapabilities;

    /**
     * The gateway's minor unit for a currency, where it differs from
     * ISO 4217's; null uses ISO 4217's.
     */
    public function minorUnits(Currency $currency): ?int;

    /**
     * @throws GatewayUnavailableException when the gateway cannot be called at all
     */
    public function authorize(PaymentRequest $request, string $idempotencyKey): GatewayResult;

    /**
     * @throws GatewayUnavailableException when the gateway cannot be called at all
     */
    public function confirm(ConfirmRequest $request, string $idempotencyKey): GatewayResult;

    public function notifications(): NotificationParser;
}
