<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Actions\PruneGatewayEventsAction;
use RefactorCircus\BoxOffice\Domains\Webhook\Actions\ReplayGatewayEventAction;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Facades\BoxOffice;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\BoxOffice\Tests\Feature\Webhook\Webhooks;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use RefactorCircus\Keystone\Testing\FakePermissions;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    $this->staff = user();
});

/**
 * An unmatched authorisation for a payment that does not exist yet.
 */
function unmatchedAuthorisation(string $merchantReference = 'pay_01later'): GatewayEventModel
{
    Webhooks::post(BoxOffice::fakeWebhook()->paymentAuthorised($merchantReference, Money::of(1250, 'USD'), 'psp_later'))->assertOk();

    return Webhooks::latest();
}

/**
 * The payment the unmatched authorisation was for, created after it.
 */
function laterPayment(string $merchantReference = 'pay_01later'): PaymentModel
{
    return PaymentModel::factory()->amount(1250, 'USD')->create([
        'customer_id' => Payments::customer(user())->id,
        'merchant_reference' => $merchantReference,
    ]);
}

it('lists the inbox newest first, filtered, without payloads', function (): void {
    Queue::fake();
    Webhooks::post(BoxOffice::fakeWebhook()->paymentAuthorised('pay_01a', Money::of(100, 'USD')))->assertOk();
    Webhooks::post(BoxOffice::fakeWebhook()->tokenDisabled('tok_1', 'cus_01a'))->assertOk();
    GatewayEventModel::factory()->create(['gateway' => 'adyen', 'status' => EventStatus::Failed]);

    $this->actingAs($this->staff)->getJson(route('box-office.gateway-events.index'))
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.gateway', 'adyen')
        ->assertJsonPath('data.1.category', 'token')
        ->assertJsonPath('data.2.amount', ['value' => 100, 'currency' => 'USD'])
        ->assertJsonPath('data.2.payload_pruned', false)
        ->assertJsonMissingPath('data.0.payload');

    $this->actingAs($this->staff)->getJson(route('box-office.gateway-events.index', ['category' => 'token']))
        ->assertOk()
        ->assertJsonCount(1, 'data');
    $this->actingAs($this->staff)->getJson(route('box-office.gateway-events.index', ['status' => 'failed', 'gateway' => 'adyen']))
        ->assertOk()
        ->assertJsonCount(1, 'data');
    $this->actingAs($this->staff)->getJson(route('box-office.gateway-events.index', ['status' => 'nope']))
        ->assertUnprocessable();
});

it('replays an unmatched event once the payment exists', function (): void {
    $event = unmatchedAuthorisation();
    $payment = laterPayment();

    $this->actingAs($this->staff)
        ->postJson(route('box-office.gateway-events.replay', $event->public_id), [], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertOk()
        ->assertJsonPath('data.id', $event->public_id)
        ->assertJsonPath('data.status', 'processed')
        ->assertJsonPath('data.attempts', 2);

    expect($payment->refresh()->status)->toBe(PaymentStatus::Succeeded);
});

it('replays only failed, unmatched and mismatched events unless forced', function (): void {
    $payment = Webhooks::processing($this->gateway, user());
    Webhooks::post(BoxOffice::fakeWebhook()->paymentAuthorised($payment->merchant_reference, $payment->money(), 'psp_1'))->assertOk();
    $event = Webhooks::latest();

    $this->actingAs($this->staff)
        ->postJson(route('box-office.gateway-events.replay', $event->public_id), [], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertUnprocessable()
        ->assertJsonPath('type', 'urn:box-office:problem:validation_error')
        ->assertJsonValidationErrors('event');

    // Forced: the record action sees the same outcome again.
    $this->actingAs($this->staff)
        ->postJson(route('box-office.gateway-events.replay', $event->public_id), ['force' => true], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertOk()
        ->assertJsonPath('data.status', 'ignored')
        ->assertJsonPath('data.error_code', 'ignored_duplicate');

    expect($payment->refresh()->status)->toBe(PaymentStatus::Succeeded);
});

it('replays through the action, returning a failure instead of throwing', function (): void {
    $event = GatewayEventModel::factory()->create(['status' => EventStatus::Failed]);
    Tables::db()->table(Tables::name('gateway_events'))->where('id', $event->id)->update(['payload' => 'not-encrypted']);

    $replayed = app(ReplayGatewayEventAction::class)->execute($event);

    expect($replayed->status)->toBe(EventStatus::Failed)
        ->and($replayed->error_code)->toBe('processing_error')
        ->and($replayed->attempts)->toBe(1);
});

it('replays an event aged to requires_reconciliation', function (): void {
    $event = unmatchedAuthorisation();
    $event->forceFill(['status' => EventStatus::RequiresReconciliation])->save();
    laterPayment();

    expect(app(ReplayGatewayEventAction::class)->execute($event)->status)->toBe(EventStatus::Processed);
});

it('needs the replay ability, and the view ability to list', function (): void {
    $event = unmatchedAuthorisation();
    config()->set('box-office.authorization.enabled', true);
    $permissions = FakePermissions::install();
    $viewer = user();
    $permissions->grant($viewer, 'box-office.events.view');

    $this->actingAs($this->staff)->getJson(route('box-office.gateway-events.index'))->assertForbidden();
    $this->actingAs($viewer)->getJson(route('box-office.gateway-events.index'))->assertOk();
    $this->actingAs($viewer)
        ->postJson(route('box-office.gateway-events.replay', $event->public_id), [], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertForbidden();

    $permissions->grant($this->staff, 'box-office.events.replay');

    $this->actingAs($this->staff)
        ->postJson(route('box-office.gateway-events.replay', $event->public_id), [], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertOk();
});

it('replays the same Idempotency-Key once', function (): void {
    $event = unmatchedAuthorisation();
    $key = (string) Str::uuid();

    $this->actingAs($this->staff)->postJson(route('box-office.gateway-events.replay', $event->public_id), [], ['Idempotency-Key' => $key])->assertOk();
    $this->actingAs($this->staff)->postJson(route('box-office.gateway-events.replay', $event->public_id), [], ['Idempotency-Key' => $key])
        ->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true');

    expect($event->refresh()->attempts)->toBe(2);
});

it('clears old payloads but keeps the events, and never a pending one', function (): void {
    config()->set('box-office.webhooks.retention_days', 90);
    $old = GatewayEventModel::factory()->create(['status' => EventStatus::Processed, 'created_at' => now()->subDays(91)]);
    $pending = GatewayEventModel::factory()->create(['status' => EventStatus::Pending, 'created_at' => now()->subDays(91)]);
    $recent = GatewayEventModel::factory()->create(['status' => EventStatus::Processed, 'created_at' => now()->subDays(89)]);

    expect(app(PruneGatewayEventsAction::class)->execute())->toBe(1)
        ->and($old->refresh()->payload)->toBeNull()
        ->and($old->category)->toBe(EventCategory::Payment)
        ->and($pending->refresh()->payload)->not->toBeNull()
        ->and($recent->refresh()->payload)->not->toBeNull()
        ->and(app(PruneGatewayEventsAction::class)->execute())->toBe(0);

    expect(fn () => app(ReplayGatewayEventAction::class)->execute($old, true))->toThrow(ValidationException::class);
});
