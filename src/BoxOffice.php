<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice;

use LogicException;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeGateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeWebhookBuilder;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;

/**
 * The public entry point, behind the `BoxOffice` facade: the gateway
 * manager, the fake gateway for tests, mounting the API routes again and
 * charging a stored method off-session from host code.
 */
final class BoxOffice
{
    public function __construct(private readonly GatewayManager $gateways) {}

    /**
     * The configured gateways; `extend()` adds a driver.
     */
    public function gateways(): GatewayManager
    {
        return $this->gateways;
    }

    /**
     * A gateway by name, or the default one.
     */
    public function gateway(?string $name = null): Gateway
    {
        return $this->gateways->gateway($name);
    }

    /**
     * Swap every gateway for a scripted fake, for tests, and return it.
     */
    public function fake(): FakeGateway
    {
        return $this->gateways->fake();
    }

    /**
     * A builder of signed notifications for the fake gateway (the active
     * fake, or the gateway named `fake`).
     */
    public function fakeWebhook(): FakeWebhookBuilder
    {
        $gateway = $this->gateways->isFaked() ? $this->gateways->gateway() : $this->gateways->gateway('fake');

        if (! $gateway instanceof FakeGateway) {
            throw new LogicException('Fake webhooks need the fake gateway: call BoxOffice::fake() first.');
        }

        return $gateway->webhook();
    }
}
