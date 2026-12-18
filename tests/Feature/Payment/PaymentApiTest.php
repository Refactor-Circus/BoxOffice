<?php

declare(strict_types=1);

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use RefactorCircus\BoxOffice\Domains\DomainServiceProvider;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Facades\BoxOffice;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\App\Models\User;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    $this->payer = user();
});

/**
 * A payment the user made over HTTP.
 *
 * @param  list<string>  $invoices
 * @param  array<string, mixed>  $extra
 */
function paidBy(User $payer, array $invoices = ['INV-1'], array $extra = []): PaymentModel
{
    $id = test()->actingAs($payer)
        ->postJson('/box-office/payments', Payments::body($invoices, $extra), ['Idempotency-Key' => (string) Str::uuid()])
        ->assertCreated()
        ->json('data.id');

    return PaymentModel::query()->where('public_id', $id)->firstOrFail();
}

it('shows a payment by its public id, and lists the caller\'s own', function (): void {
    $mine = paidBy($this->payer);
    paidBy(user(), ['INV-2']);

    $this->actingAs($this->payer)->getJson("/box-office/payments/{$mine->public_id}")
        ->assertOk()
        ->assertJsonPath('data.id', $mine->public_id)
        ->assertJsonPath('data.lines.0.key', 'INV-1');

    $this->actingAs($this->payer)->getJson("/box-office/payments/{$mine->id}")->assertNotFound();

    $this->actingAs($this->payer)->getJson('/box-office/payments')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $mine->public_id);

    $this->actingAs($this->payer)->getJson('/box-office/payments?status=failed')->assertJsonCount(0, 'data');
});

it('lists a payment\'s gateway events, never their payloads', function (): void {
    $payment = paidBy($this->payer);
    GatewayEventModel::factory()->create(['merchant_account' => '', 'merchant_reference' => $payment->merchant_reference, 'payload' => '{"secret":"x"}']);
    GatewayEventModel::factory()->create(['merchant_account' => '']);

    $this->actingAs($this->payer)->getJson("/box-office/payments/{$payment->public_id}/events")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.type', 'payment.authorised')
        ->assertJsonMissingPath('data.0.payload');
});

it('lists a payable type\'s open items', function (): void {
    $this->actingAs($this->payer)->getJson('/box-office/payables/invoice')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.number', 'INV-1');

    $this->actingAs($this->payer)->getJson('/box-office/payables/unknown')
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('payable_type', 'errors');
});

it('mounts the API again under another prefix', function (): void {
    BoxOffice::routes('billing', name: 'box-office.billing.');
    Route::getRoutes()->refreshNameLookups();

    expect(Route::has('box-office.billing.payments.store'))->toBeTrue()
        ->and(Route::has('box-office.payments.store'))->toBeTrue();

    $this->actingAs($this->payer)
        ->postJson('/billing/payments', Payments::body(), ['Idempotency-Key' => 'mounted-1'])
        ->assertCreated();

    $this->actingAs($this->payer)
        ->postJson('/billing/payments', Payments::body(['INV-404']), ['Idempotency-Key' => 'mounted-2'])
        ->assertUnprocessable()
        ->assertJsonPath('type', 'urn:box-office:problem:validation_error');
});

it('loads no API route while box-office.routes.enabled is false, keeping the webhook routes', function (): void {
    /** @var list<class-string<ServiceProvider>> $providers */
    $providers = (fn (): array => $this->providers)->call(new DomainServiceProvider(app()));

    /**
     * Boot every domain again on an empty route table, and name what loads.
     *
     * @return list<string>
     */
    $boot = static function () use ($providers): array {
        Route::setRoutes(new RouteCollection);

        foreach ($providers as $provider) {
            app()->register($provider, force: true);
        }

        return array_values(array_filter(array_map(static fn (RoutingRoute $route): ?string => $route->getName(), Route::getRoutes()->getRoutes())));
    };

    expect($boot())->toContain('box-office.payments.store', 'box-office.methods.store', 'box-office.webhooks.receive');

    config()->set('box-office.routes.enabled', false);

    expect($boot())->toEqualCanonicalizing(['box-office.webhooks.receive', 'box-office.webhooks.tokens']);
});

describe('with authorization on', function (): void {
    beforeEach(function (): void {
        config()->set('box-office.authorization.enabled', true);
        $this->permissions = FakePermissions::install();
        $this->other = user();

        foreach ([$this->payer, $this->other] as $user) {
            $this->permissions->grant($user, 'box-office.payments.create')->grant($user, 'box-office.payments.view');
        }
    });

    it('forbids viewing or confirming another payer\'s payment', function (): void {
        $payment = paidBy($this->payer);

        $this->actingAs($this->payer)->getJson("/box-office/payments/{$payment->public_id}")->assertOk();
        $this->actingAs($this->other)->getJson("/box-office/payments/{$payment->public_id}")->assertForbidden();
        $this->actingAs($this->other)->getJson("/box-office/payments/{$payment->public_id}/events")->assertForbidden();
        $this->actingAs($this->other)
            ->postJson("/box-office/payments/{$payment->public_id}/confirm", ['payload' => ['x' => 'y']], ['Idempotency-Key' => 'c-1'])
            ->assertForbidden();
    });

    it('lists everyone\'s payments only with view-any', function (): void {
        paidBy($this->payer);
        paidBy($this->other, ['INV-2']);

        $this->actingAs($this->other)->getJson('/box-office/payments')->assertJsonCount(1, 'data');

        $this->permissions->grant($this->other, 'box-office.payments.view-any');

        $this->actingAs($this->other)->getJson('/box-office/payments')->assertJsonCount(2, 'data');
    });

    it('needs the create ability to pay', function (): void {
        $this->actingAs(user())
            ->postJson('/box-office/payments', Payments::body(), ['Idempotency-Key' => 'no-create'])
            ->assertForbidden();

        $this->gateway->assertNothingSent();
    });
});

it('keeps tokens, addresses and card data out of the tables, the logs and the events', function (): void {
    // Server-posted encrypted card fields (SAQ A-EP) are opt-in.
    config()->set('box-office.methods.card.server_side_encrypted_fields', true);
    $logged = [];
    Log::listen(function (MessageLogged $message) use (&$logged): void {
        $logged[] = $message->message.json_encode($message->context);
    });
    // Fake BoxOffice's own events; models still fire theirs.
    Event::fake([static fn (string $name): bool => str_starts_with($name, 'RefactorCircus\\BoxOffice\\')]);

    $this->gateway->authorizeReturns(GatewayResult::authorised('PSP-1', token: 'tok_SECRET_TOKEN', networkTransactionReference: 'NTR_SECRET'));

    paidBy($this->payer, ['INV-1'], [
        'payment_method' => ['gateway_payload' => ['type' => 'scheme', 'encryptedCardNumber' => 'adyenjs_ENCRYPTED_PAN']],
        'setup_future_usage' => 'on_session',
        'billing_address' => ['line1' => '742 Evergreen Terrace', 'city' => 'Springfield', 'postal_code' => '49007', 'country' => 'US'],
        'browser_info' => ['user_agent' => 'Mozilla/5.0', 'accept_header' => 'text/html'],
    ]);

    $secrets = ['tok_SECRET_TOKEN', 'NTR_SECRET', '742 Evergreen', 'adyenjs_ENCRYPTED_PAN'];
    $rows = '';

    foreach (array_keys(Tables::DEFAULTS) as $key) {
        $rows .= json_encode(Tables::db()->table(Tables::name($key))->get()->all());
    }

    $events = '';

    foreach (Event::dispatchedEvents() as $class => $dispatches) {
        foreach ($dispatches as $dispatch) {
            $events .= $class.serialize($dispatch[0] ?? null);
        }
    }

    foreach ($secrets as $secret) {
        expect($rows)->not->toContain($secret)
            ->and(implode("\n", $logged))->not->toContain($secret)
            ->and($events)->not->toContain($secret);
    }

    expect(Event::dispatchedEvents())->not->toBeEmpty();
});
