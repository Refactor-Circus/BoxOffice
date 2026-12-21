<?php

declare(strict_types=1);

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Jobs\ProcessGatewayEventJob;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Domains\Webhook\WebhookServiceProvider;
use RefactorCircus\BoxOffice\Facades\BoxOffice;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\BoxOffice\Tests\Feature\Webhook\Webhooks;
use RefactorCircus\BoxOffice\Tests\Fixtures\Adyen\AdyenFixtures;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\InvoicePayable;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
});

it('stores and queues a verified notification and acknowledges it before processing', function (): void {
    Queue::fake();
    $webhook = BoxOffice::fakeWebhook()->paymentAuthorised('pay_01unknown', Money::of(1250, 'USD'), 'psp_1');

    Webhooks::post($webhook)->assertOk()->assertExactJson(['received' => true]);

    $event = GatewayEventModel::query()->sole();

    expect($event->status)->toBe(EventStatus::Pending)
        ->and($event->attempts)->toBe(0)
        ->and($event->processed_at)->toBeNull()
        ->and($event->public_id)->toStartWith('evt_')
        ->and($event->gateway)->toBe('fake')
        ->and($event->category)->toBe(EventCategory::Payment)
        ->and($event->type)->toBe('payment.authorised')
        ->and($event->reference)->toBe('psp_1')
        ->and($event->merchant_reference)->toBe('pay_01unknown')
        ->and($event->success)->toBeTrue()
        ->and($event->amount_minor)->toBe(1250)
        ->and($event->currency)->toBe('USD')
        ->and($event->environment)->toBe('test')
        ->and($event->occurred_at)->not->toBeNull();

    Queue::assertPushed(ProcessGatewayEventJob::class, fn (ProcessGatewayEventJob $job): bool => $job->eventId === $event->id);
});

it('keeps the raw notification encrypted at rest', function (): void {
    Queue::fake();
    $webhook = BoxOffice::fakeWebhook()->tokenCreated('tok_secret_1234', 'cus_01payer');

    Webhooks::post($webhook)->assertOk();

    $raw = (string) Tables::db()->table(Tables::name('gateway_events'))->value('payload');
    $event = GatewayEventModel::query()->sole();

    expect($raw)->not->toContain('tok_secret_1234')
        ->and($raw)->not->toContain('cus_01payer')
        ->and($event->payload)->toContain('tok_secret_1234')
        ->and(json_decode((string) $event->payload, true)['raw'])->toBe($webhook->notifications()[0])
        ->and($event->toArray())->not->toHaveKey('payload');
});

it('stores a redelivered notification once and queues only events new to the inbox', function (): void {
    Queue::fake();
    $webhook = BoxOffice::fakeWebhook()->paymentAuthorised('pay_01a', Money::of(100, 'USD'));

    Webhooks::post($webhook)->assertOk();
    Webhooks::post($webhook)->assertOk();

    expect(GatewayEventModel::query()->count())->toBe(1);
    Queue::assertPushed(ProcessGatewayEventJob::class, 1);

    // The same batch again with one more notification: only that one is new.
    Webhooks::post($webhook->paymentAuthorised('pay_01b', Money::of(200, 'USD')))->assertOk();

    $new = GatewayEventModel::query()->where('merchant_reference', 'pay_01b')->sole();

    expect(GatewayEventModel::query()->count())->toBe(2);
    Queue::assertPushed(ProcessGatewayEventJob::class, 2);
    Queue::assertPushed(ProcessGatewayEventJob::class, fn (ProcessGatewayEventJob $job): bool => $job->eventId === $new->id);
});

it('processes on a sync queue once stored', function (): void {
    $payment = Webhooks::processing($this->gateway, user());

    Webhooks::post(BoxOffice::fakeWebhook()->paymentAuthorised($payment->merchant_reference, $payment->money(), 'psp_sync'))
        ->assertOk()
        ->assertExactJson(['received' => true]);

    expect(Webhooks::latest()->status)->toBe(EventStatus::Processed)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Succeeded);
});

it('reports a job the queue refuses and leaves the event pending', function (): void {
    Exceptions::fake();
    config()->set('box-office.queue.connection', 'missing-connection');

    Webhooks::post(BoxOffice::fakeWebhook()->paymentAuthorised('pay_01a', Money::of(100, 'USD')))->assertOk();

    expect(Webhooks::latest()->status)->toBe(EventStatus::Pending);
    Exceptions::assertReported(InvalidArgumentException::class);
});

it('answers 503 while the gateway has no webhook secret', function (): void {
    Queue::fake();
    $webhook = BoxOffice::fakeWebhook()->paymentAuthorised('pay_01a', Money::of(100, 'USD'));
    $this->gateway->withWebhookSecret(null);

    Webhooks::post($webhook)->assertStatus(503);

    expect(GatewayEventModel::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('answers 403 to a bad signature or another environment', function (): void {
    Queue::fake();

    Webhooks::post(BoxOffice::fakeWebhook()->signedWith('wrong-secret')->paymentAuthorised('pay_01a', Money::of(100, 'USD')))
        ->assertForbidden();
    Webhooks::post(BoxOffice::fakeWebhook()->signedWith(null)->paymentAuthorised('pay_01a', Money::of(100, 'USD')))
        ->assertForbidden();
    Webhooks::post(BoxOffice::fakeWebhook()->environment('live')->paymentAuthorised('pay_01a', Money::of(100, 'USD')))
        ->assertForbidden();

    expect(GatewayEventModel::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('verifies the raw body, which string-trimming middleware leaves alone', function (): void {
    Queue::fake();
    $webhook = BoxOffice::fakeWebhook()->notification([
        'category' => 'other',
        'type' => 'report.available',
        'success' => true,
        'reason' => '  padded  ',
        'note' => '',
    ]);

    Webhooks::post($webhook)->assertOk();

    $raw = json_decode((string) Webhooks::latest()->payload, true)['raw'];

    expect($raw['reason'])->toBe('  padded  ')
        ->and($raw['note'])->toBe('');
});

it('answers 404 for a gateway that is not configured', function (): void {
    BoxOffice::gateways()->forget();

    $this->call('POST', route('box-office.webhooks.receive', 'nowhere'), content: '{}')->assertNotFound();
});

it('registers no webhook route unless webhooks are enabled', function (mixed $enabled): void {
    config()->set('box-office.webhooks.enabled', $enabled);
    app('router')->setRoutes(new RouteCollection);

    (new WebhookServiceProvider(app()))->boot();

    $this->call('POST', '/box-office/webhooks/fake', server: ['CONTENT_TYPE' => 'application/json'], content: '{}')->assertNotFound();
    expect(app('router')->has('box-office.webhooks.receive'))->toBeFalse()
        ->and(app('router')->has('box-office.gateway-events.index'))->toBeTrue();
})->with([false, 'true', 1]);

it('keeps the webhook routes out of the authenticated API group', function (): void {
    $route = app('router')->getRoutes()->getByName('box-office.webhooks.receive');

    expect($route?->uri())->toBe('box-office/webhooks/{gateway}')
        ->and($route?->gatherMiddleware())->not->toContain('auth:api')
        ->and(app('router')->getRoutes()->getByName('box-office.webhooks.tokens')?->uri())->toBe('box-office/webhooks/{gateway}/tokens');
});

describe('Adyen', function (): void {
    beforeEach(function (): void {
        BoxOffice::gateways()->forget();
        Webhooks::configureAdyen();

        $customer = CustomerModel::factory()->forPayer(user())->create(['gateway' => 'adyen', 'merchant_account' => AdyenFixtures::MERCHANT, 'environment' => 'test']);
        $this->payment = PaymentModel::factory()->amount(1000, 'USD')->create(['customer_id' => $customer->id, 'merchant_reference' => 'pay_01adyen']);
    });

    it('stores, acknowledges and applies a signed Standard notification', function (): void {
        Webhooks::postAdyen(AdyenFixtures::notification(['merchantReference' => 'pay_01adyen']))
            ->assertOk()
            ->assertContent('[accepted]');

        $event = Webhooks::latest();

        expect($event->gateway)->toBe('adyen')
            ->and($event->merchant_account)->toBe(AdyenFixtures::MERCHANT)
            ->and($event->type)->toBe('AUTHORISATION')
            ->and($event->reference)->toBe('QFQTPCQ8HXSKGK82')
            ->and($event->status)->toBe(EventStatus::Processed)
            ->and($this->payment->refresh()->status)->toBe(PaymentStatus::Succeeded)
            ->and($this->payment->reference)->toBe('QFQTPCQ8HXSKGK82')
            ->and(InvoicePayable::called())->toContain('secured');
    });

    it('stores a redelivered Standard notification once', function (): void {
        Queue::fake();
        $body = AdyenFixtures::notification(['merchantReference' => 'pay_01adyen']);

        Webhooks::postAdyen($body)->assertOk();
        Webhooks::postAdyen($body)->assertOk();

        expect(GatewayEventModel::query()->count())->toBe(1);
        Queue::assertPushed(ProcessGatewayEventJob::class, 1);
    });

    it('refuses a bad signature, the wrong environment and a missing key', function (): void {
        Queue::fake();

        Webhooks::postAdyen(AdyenFixtures::notification(key: AdyenFixtures::OTHER_KEY))->assertForbidden();
        Webhooks::postAdyen(AdyenFixtures::notification(live: 'true'))->assertForbidden();

        config()->set('box-office.gateways.adyen.webhook_hmac_key', null);
        BoxOffice::gateways()->forget();

        Webhooks::postAdyen(AdyenFixtures::notification())->assertStatus(503);

        expect(GatewayEventModel::query()->count())->toBe(0);
    });

    it('stores a token webhook posted to the token route', function (): void {
        Webhooks::postAdyenToken(AdyenFixtures::json('token-created'))
            ->assertOk()
            ->assertContent('[accepted]');

        $event = Webhooks::latest();

        expect($event->category)->toBe(EventCategory::Token)
            ->and($event->type)->toBe('recurring.token.created')
            ->and($event->status)->toBe(EventStatus::Unmatched);

        Webhooks::postAdyenToken(AdyenFixtures::json('token-created'), AdyenFixtures::OTHER_KEY)->assertForbidden();
    });
});
