<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Feature\Gateway\Harnesses;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Gateway\Testing\ConformanceHarness;
use RefactorCircus\BoxOffice\Domains\Gateway\Testing\ConformanceScenario;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Tests\Fixtures\Adyen\AdyenFixtures;

/**
 * Runs the conformance scenarios against the Adyen driver, its HTTP calls
 * answered from recorded-shape fixtures.
 */
final class AdyenHarness implements ConformanceHarness
{
    public function __construct()
    {
        Sleep::fake();

        Config::set('box-office.gateways.adyen', [
            ...(array) Config::get('box-office.gateways.adyen'),
            'api_key' => 'test_api_key',
            'merchant_account' => AdyenFixtures::MERCHANT,
            'environment' => 'test',
            'webhook_hmac_key' => AdyenFixtures::HMAC_KEY,
        ]);
    }

    public function gateway(): Gateway
    {
        return app(GatewayManager::class)->gateway('adyen');
    }

    public function arrange(ConformanceScenario $scenario): void
    {
        $response = match ($scenario) {
            ConformanceScenario::AuthorizeAuthorised => Http::response(AdyenFixtures::json('payments-authorised')),
            ConformanceScenario::AuthorizeRefused => Http::response(AdyenFixtures::json('payments-refused')),
            ConformanceScenario::AuthorizeActionRequired => Http::response(AdyenFixtures::json('payments-challenge')),
            ConformanceScenario::AuthorizeUnknown => Http::response(AdyenFixtures::json('error-500'), 500),
            ConformanceScenario::AuthorizeNotSent => Http::failedConnection(),
            ConformanceScenario::Confirm => Http::response(AdyenFixtures::json('payments-details-authorised')),
            ConformanceScenario::CapturePartial, ConformanceScenario::Cancel, ConformanceScenario::Refund => Http::response(AdyenFixtures::json('modification-received'), 201),
            ConformanceScenario::Setup => Http::response(AdyenFixtures::json('payments-stored-authorised')),
            ConformanceScenario::Session => Http::response(AdyenFixtures::json('sessions-created'), 201),
            ConformanceScenario::DisableToken => Http::response(null, 204),
            ConformanceScenario::Notification => null,
        };

        if ($response !== null) {
            Http::fake(['*' => $response]);
        }
    }

    public function notification(string $merchantReference, Money $amount): Request
    {
        return AdyenFixtures::request(AdyenFixtures::notification(['merchantReference' => $merchantReference, 'amount' => $amount->toArray()]));
    }

    public function forgedNotification(string $merchantReference, Money $amount): Request
    {
        return AdyenFixtures::request(AdyenFixtures::notification(['merchantReference' => $merchantReference, 'amount' => $amount->toArray()], AdyenFixtures::OTHER_KEY));
    }
}
