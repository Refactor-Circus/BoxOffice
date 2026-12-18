<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Domains\Gateway\Testing\GatewayConformance;
use RefactorCircus\BoxOffice\Tests\Feature\Gateway\Harnesses\AdyenHarness;
use RefactorCircus\BoxOffice\Tests\Feature\Gateway\Harnesses\FakeHarness;

it('passes the conformance scenarios with the fake driver', function (string $scenario): void {
    GatewayConformance::run(new FakeHarness, $scenario);
})->with(GatewayConformance::names());

it('passes the conformance scenarios with the Adyen driver', function (string $scenario): void {
    GatewayConformance::run(new AdyenHarness, $scenario);
})->with(GatewayConformance::names());
