<?php

declare(strict_types=1);

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Facades\BoxOffice;
use RefactorCircus\BoxOffice\Support\Encryption\BlindIndex;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\BoxOffice\Tests\Feature\Webhook\Webhooks;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;

it('lists the webhook inbox', function (): void {
    $event = GatewayEventModel::factory()->create(['status' => EventStatus::Failed, 'error_code' => 'processing_error']);
    GatewayEventModel::factory()->create(['status' => EventStatus::Processed]);

    $this->artisan('box-office:webhooks', ['--status' => 'failed'])
        ->expectsOutputToContain($event->public_id)
        ->expectsOutputToContain('processing_error')
        ->expectsOutputToContain('Page 1 of 1 (1 events).')
        ->assertSuccessful();
});

it('replays a stored event, refusing one already processed unless forced', function (): void {
    Payments::setUp();
    Webhooks::post(BoxOffice::fakeWebhook()->paymentAuthorised('pay_01later', Money::of(1250, 'USD'), 'psp_later'))->assertOk();
    $event = Webhooks::latest();
    $processed = GatewayEventModel::factory()->create(['status' => EventStatus::Processed]);

    expect($event->status)->toBe(EventStatus::Unmatched);

    $this->artisan('box-office:webhooks:replay', ['event' => $processed->public_id])->expectsOutputToContain('event')->assertFailed();
    $this->artisan('box-office:webhooks:replay', ['event' => 'evt_missing'])->expectsOutputToContain('No gateway event')->assertFailed();

    PaymentModel::factory()->amount(1250, 'USD')->create(['customer_id' => Payments::customer(user())->id, 'merchant_reference' => 'pay_01later']);

    $this->artisan('box-office:webhooks:replay', ['event' => $event->public_id])
        ->expectsOutputToContain('processed')
        ->assertSuccessful();

    expect($event->refresh()->status)->toBe(EventStatus::Processed);
});

it('prunes old webhook payloads and idempotency keys', function (): void {
    Carbon::setTestNow('2026-12-18 12:00:00');
    $old = GatewayEventModel::factory()->create(['status' => EventStatus::Processed, 'created_at' => now()->subDays(91)]);
    IdempotencyKeyModel::factory()->create(['expires_at' => now()->subMinute()]);
    IdempotencyKeyModel::factory()->create(['expires_at' => now()->addHour()]);

    $this->artisan('box-office:webhooks:prune')->expectsOutputToContain('Cleared the payload of 1 gateway event.')->assertSuccessful();
    $this->artisan('box-office:idempotency:prune')->expectsOutputToContain('Pruned 1 idempotency key.')->assertSuccessful();

    expect($old->refresh()->payload)->toBeNull()
        ->and(IdempotencyKeyModel::query()->count())->toBe(1);
});

it('rotates a token written under the previous key so only the new key reads it', function (): void {
    $oldKey = str_repeat('o', 32);
    $newKey = str_repeat('n', 32);

    config()->set('box-office.encryption', ['key' => 'base64:'.base64_encode($oldKey), 'previous_keys' => [], 'index_key' => null]);
    $method = MethodModel::factory()->create(['token' => 'tok_rotate_me']);

    config()->set('box-office.encryption', ['key' => 'base64:'.base64_encode($newKey), 'previous_keys' => ['base64:'.base64_encode($oldKey)], 'index_key' => null]);

    // Before rotating, the previous key still reads it.
    expect($method->refresh()->token)->toBe('tok_rotate_me');

    $this->artisan('box-office:encryption:rotate', ['--chunk' => 1])->expectsOutputToContain('Every encrypted column is now under the current key.')->assertSuccessful();

    $stored = (string) Tables::db()->table(Tables::name('methods'))->where('id', $method->id)->value('token');

    expect((new Encrypter($newKey, 'aes-256-cbc'))->decryptString($stored))->toBe('tok_rotate_me')
        ->and(fn (): string => (new Encrypter($oldKey, 'aes-256-cbc'))->decryptString($stored))->toThrow(DecryptException::class)
        ->and($method->refresh()->token_hash)->toBe(app(BlindIndex::class)->hash('tok_rotate_me'));

    config()->set('box-office.encryption.previous_keys', []);

    expect($method->refresh()->token)->toBe('tok_rotate_me');
});

it('refuses a bad chunk size and explains an unreadable value', function (): void {
    $this->artisan('box-office:encryption:rotate', ['--chunk' => 0])->assertExitCode(2);

    MethodModel::factory()->create();
    config()->set('box-office.encryption', ['key' => 'base64:'.base64_encode(str_repeat('z', 32)), 'previous_keys' => [], 'index_key' => null]);

    $this->artisan('box-office:encryption:rotate')->expectsOutputToContain('previous_keys')->assertFailed();
});
