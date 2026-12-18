<?php

declare(strict_types=1);

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Exceptions\InvalidEncryptionKeyException;
use RefactorCircus\BoxOffice\Support\Encryption\BlindIndex;
use RefactorCircus\BoxOffice\Support\Encryption\KeyRing;
use RefactorCircus\BoxOffice\Support\Tables;

/**
 * A column's value as stored, bypassing the model's casts.
 */
function storedValue(Model $model, string $column): mixed
{
    return Tables::db()->table($model->getTable())->where('id', $model->getKey())->value($column);
}

function key32(string $fill): string
{
    return 'base64:'.base64_encode(str_repeat($fill, 32));
}

dataset('encrypted columns', [
    'methods.token' => [MethodModel::class, 'token', 'tok_secret_123'],
    'methods.network_transaction_reference' => [MethodModel::class, 'network_transaction_reference', 'NTR-SECRET-1'],
    'methods.billing_address' => [MethodModel::class, 'billing_address', ['line1' => '1 Secret Street', 'country' => 'US']],
    'payments.next_action' => [PaymentModel::class, 'next_action', ['type' => 'redirect', 'client_payload' => ['url' => 'https://secret.example']]],
    'payments.encrypted_context' => [PaymentModel::class, 'encrypted_context', ['browser_info' => ['userAgent' => 'Secret Browser']]],
    'method_setups.next_action' => [MethodSetupModel::class, 'next_action', ['type' => 'three_ds_challenge', 'client_payload' => ['token' => 'secret-3ds']]],
    'method_setups.encrypted_context' => [MethodSetupModel::class, 'encrypted_context', ['ip_address' => '203.0.113.9', 'user_agent' => 'Secret Browser']],
    'idempotency_keys.response_body' => [IdempotencyKeyModel::class, 'response_body', '{"id":"pay_secret"}'],
    'gateway_events.payload' => [GatewayEventModel::class, 'payload', '{"pspReference":"SECRET-PSP"}'],
]);

it('encrypts each sensitive column at rest and reads it back', function (string $model, string $column, string|array $value): void {
    /** @var Model $record */
    $record = $model::factory()->create([$column => $value]);
    $stored = storedValue($record, $column);
    $plain = is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : $value;

    expect($stored)->toBeString()
        ->and($stored)->not->toContain(is_array($value) ? (string) array_key_first($value) : $value)
        ->and(app(KeyRing::class)->encrypter()->decryptString($stored))->toBe($plain)
        ->and($model::query()->findOrFail($record->getKey())->getAttribute($column))->toBe($value);
})->with('encrypted columns');

it('stores a null encrypted column as null', function (): void {
    $payment = PaymentModel::factory()->create(['next_action' => null]);

    expect(storedValue($payment, 'next_action'))->toBeNull()
        ->and($payment->refresh()->next_action)->toBeNull();
});

it('encrypts under its own key when one is set, not the app key', function (): void {
    config()->set('box-office.encryption.key', key32('b'));

    $method = MethodModel::factory()->create(['token' => 'tok_own_key']);
    $stored = (string) storedValue($method, 'token');

    expect(fn () => Crypt::decryptString($stored))->toThrow(DecryptException::class)
        ->and($method->refresh()->token)->toBe('tok_own_key');
});

it('reads values written under a previous key, re-encrypts them under the current key, and then needs only the current key', function (): void {
    config()->set('box-office.encryption.key', key32('c'));
    $method = MethodModel::factory()->create(['token' => 'tok_rotated', 'billing_address' => ['line1' => '2 Old Road']]);
    $old = (string) storedValue($method, 'token');

    // Rotate: a new key, the old one kept as previous.
    config()->set('box-office.encryption.key', key32('d'));
    config()->set('box-office.encryption.previous_keys', [key32('c')]);

    $method = MethodModel::query()->findOrFail($method->id);

    expect($method->token)->toBe('tok_rotated')
        ->and(app(KeyRing::class)->isCurrent($old))->toBeFalse();

    // Re-encrypting is reading and writing back.
    $method->token = $method->token;
    $method->billing_address = $method->billing_address;
    $method->save();

    $new = (string) storedValue($method, 'token');

    expect($new)->not->toBe($old)
        ->and(app(KeyRing::class)->isCurrent($new))->toBeTrue()
        ->and(app(KeyRing::class)->isCurrent(app(KeyRing::class)->reencrypt($old)))->toBeTrue();

    // The previous key is dropped: the rotated row still reads.
    config()->set('box-office.encryption.previous_keys', []);

    $method = MethodModel::query()->findOrFail($method->id);

    expect($method->token)->toBe('tok_rotated')
        ->and($method->billing_address)->toBe(['line1' => '2 Old Road'])
        ->and(fn () => app(KeyRing::class)->encrypter()->decryptString($old))->toThrow(DecryptException::class);
});

it('falls back to the app key and its previous keys', function (): void {
    $appKey = (string) config('app.key');
    $method = MethodModel::factory()->create(['token' => 'tok_app_key']);

    expect(Crypt::decryptString((string) storedValue($method, 'token')))->toBe('tok_app_key');

    config()->set('app.key', key32('e'));
    config()->set('app.previous_keys', [$appKey]);

    expect(MethodModel::query()->findOrFail($method->id)->token)->toBe('tok_app_key');
});

it('accepts a raw key as well as a base64 one', function (): void {
    config()->set('box-office.encryption.key', str_repeat('r', 32));

    $method = MethodModel::factory()->create(['token' => 'tok_raw_key']);

    expect($method->refresh()->token)->toBe('tok_raw_key');
});

it('refuses a key the cipher cannot use, naming the config key', function (): void {
    config()->set('box-office.encryption.key', 'too-short');

    app(KeyRing::class);
})->throws(InvalidEncryptionKeyException::class, '[box-office.encryption.key]');

it('refuses to run without any key', function (): void {
    config()->set('app.key', null);
    config()->set('box-office.encryption.key', null);

    app(KeyRing::class);
})->throws(InvalidEncryptionKeyException::class);

it('indexes tokens with the configured index key', function (): void {
    config()->set('box-office.encryption.index_key', 'base64:'.base64_encode('my-index-key'));

    expect(app(BlindIndex::class)->hash('tok_1'))->toBe(hash_hmac('sha256', 'tok_1', 'my-index-key'));
});

it('derives the index key from the encryption key when none is set', function (): void {
    config()->set('box-office.encryption.key', key32('f'));
    $first = app(BlindIndex::class)->hash('tok_1');

    config()->set('box-office.encryption.key', key32('g'));

    expect($first)->toHaveLength(64)
        ->not->toBe(hash('sha256', 'tok_1'))
        ->not->toBe(app(BlindIndex::class)->hash('tok_1'));
});

it('stores a method\'s token hash as its blind index', function (): void {
    $method = MethodModel::factory()->create();

    expect($method->token_hash)->toBe(app(BlindIndex::class)->hash($method->token));
});
