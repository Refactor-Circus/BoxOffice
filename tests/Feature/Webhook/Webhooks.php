<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Feature\Webhook;

use Illuminate\Testing\TestResponse;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenSignature;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeGateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeWebhookBuilder;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Tests\Feature\Operations\Operations;
use RefactorCircus\BoxOffice\Tests\Fixtures\Adyen\AdyenFixtures;
use Symfony\Component\HttpFoundation\Response;
use Workbench\App\Models\User;

/**
 * The webhook tests' helpers: posting a fake or Adyen notification to the
 * webhook route, a payment still waiting for its outcome, and the Adyen
 * gateway configured with the published HMAC key.
 */
final class Webhooks
{
    /**
     * @return TestResponse<Response>
     */
    public static function post(FakeWebhookBuilder $webhook, string $gateway = 'fake'): TestResponse
    {
        return test()->call('POST', route('box-office.webhooks.receive', $gateway), server: $webhook->server(), content: $webhook->body());
    }

    /**
     * Post a body as Adyen's Standard webhook does.
     *
     * @param  array<string, mixed>  $body
     * @return TestResponse<Response>
     */
    public static function postAdyen(array $body): TestResponse
    {
        return test()->call('POST', route('box-office.webhooks.receive', 'adyen'), server: ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode($body));
    }

    /**
     * Post a body as Adyen's token lifecycle webhook does: signed over the
     * raw body, to the gateway's token URL.
     *
     * @param  array<string, mixed>  $body
     * @return TestResponse<Response>
     */
    public static function postAdyenToken(array $body, string $key = AdyenFixtures::HMAC_KEY): TestResponse
    {
        $raw = (string) json_encode($body);

        return test()->call('POST', route('box-office.webhooks.tokens', 'adyen'), server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_HMACSIGNATURE' => (string) AdyenSignature::sign($raw, $key),
            'HTTP_PROTOCOL' => 'HmacSHA256',
        ], content: $raw);
    }

    /**
     * The Adyen gateway, configured with the published HMAC key for both of
     * its webhooks.
     */
    public static function configureAdyen(): void
    {
        config()->set('box-office.gateways.adyen', [
            ...(array) config('box-office.gateways.adyen'),
            'api_key' => 'test_api_key',
            'merchant_account' => AdyenFixtures::MERCHANT,
            'environment' => 'test',
            'webhook_hmac_key' => AdyenFixtures::HMAC_KEY,
            'token_webhook_hmac_key' => AdyenFixtures::HMAC_KEY,
        ]);
    }

    /**
     * A payment whose authorisation the gateway answered as pending: it
     * waits in `processing` for the webhook.
     */
    public static function processing(FakeGateway $gateway, User $payer, bool $manual = false): PaymentModel
    {
        $gateway->authorizeReturns(GatewayResult::pending());

        return $manual ? Operations::authorised($payer) : Operations::paid($payer);
    }

    public static function latest(): GatewayEventModel
    {
        return GatewayEventModel::query()->latest('id')->firstOrFail();
    }
}
