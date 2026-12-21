<?php

declare(strict_types=1);

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\ConsentModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Actions\RotateEncryptionAction;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Support\Encryption\BlindIndex;
use RefactorCircus\BoxOffice\Support\Tables;

const ROTATION_OLD_KEY = 'base64:b29vb29vb29vb29vb29vb29vb29vb29vb29vb29vb28=';
const ROTATION_NEW_KEY = 'base64:bm5ubm5ubm5ubm5ubm5ubm5ubm5ubm5ubm5ubm5ubm4=';

beforeEach(function (): void {
    config()->set('box-office.encryption', ['key' => ROTATION_OLD_KEY, 'previous_keys' => [], 'index_key' => null]);
});

/**
 * The raw stored value of a column.
 */
function rotatedColumnValue(string $table, int $id, string $column): string
{
    return (string) Tables::db()->table(Tables::name($table))->where('id', $id)->value($column);
}

function readsUnder(string $key, string $payload): bool
{
    try {
        (new Encrypter(base64_decode(substr($key, 7)), 'aes-256-cbc'))->decryptString($payload);

        return true;
    } catch (DecryptException) {
        return false;
    }
}

it('re-encrypts every encrypted column and moves every blind index to the new key, idempotently', function (): void {
    Carbon::setTestNow('2026-12-18 11:00:00');
    $method = MethodModel::factory()->create(['token' => 'tok_secret', 'network_transaction_reference' => 'NTR-1', 'billing_address' => ['line1' => '1 Main St']]);
    $consent = ConsentModel::factory()->create(['token_hash' => $method->token_hash]);
    $payment = PaymentModel::factory()->create(['next_action' => ['type' => 'redirect'], 'encrypted_context' => ['browser' => 'x']]);
    $setup = MethodSetupModel::factory()->create(['next_action' => ['type' => 'await'], 'encrypted_context' => ['label' => 'Card']]);
    $key = IdempotencyKeyModel::factory()->create(['response_body' => '{"ok":true}']);
    $event = GatewayEventModel::factory()->create(['payload' => '{"raw":{}}']);
    $oldHash = $method->token_hash;

    config()->set('box-office.encryption', ['key' => ROTATION_NEW_KEY, 'previous_keys' => [ROTATION_OLD_KEY], 'index_key' => null]);
    Carbon::setTestNow('2026-12-18 12:00:00');

    $counts = app(RotateEncryptionAction::class)->execute(2);

    expect($counts)->toBe([
        'methods' => 1,
        'payments' => 1,
        'method_setups' => 1,
        'idempotency_keys' => 1,
        'gateway_events' => 1,
        'token_hashes' => 1,
        'consents' => 1,
    ]);

    $columns = [
        ['methods', $method->id, 'token'],
        ['methods', $method->id, 'network_transaction_reference'],
        ['methods', $method->id, 'billing_address'],
        ['payments', $payment->id, 'next_action'],
        ['payments', $payment->id, 'encrypted_context'],
        ['method_setups', $setup->id, 'next_action'],
        ['method_setups', $setup->id, 'encrypted_context'],
        ['idempotency_keys', $key->id, 'response_body'],
        ['gateway_events', $event->id, 'payload'],
    ];

    foreach ($columns as [$table, $id, $column]) {
        expect(readsUnder(ROTATION_NEW_KEY, rotatedColumnValue($table, $id, $column)))->toBeTrue()
            ->and(readsUnder(ROTATION_OLD_KEY, rotatedColumnValue($table, $id, $column)))->toBeFalse();
    }

    $newHash = app(BlindIndex::class)->hash('tok_secret');

    expect($newHash)->not->toBe($oldHash)
        ->and(rotatedColumnValue('methods', $method->id, 'token_hash'))->toBe($newHash)
        ->and(rotatedColumnValue('consents', $consent->id, 'token_hash'))->toBe($newHash)
        ->and($method->refresh()->updated_at?->toDateTimeString())->toBe('2026-12-18 11:00:00');

    // Readable with the new key alone, and a second run changes nothing.
    config()->set('box-office.encryption.previous_keys', []);

    expect($method->refresh()->token)->toBe('tok_secret')
        ->and($payment->refresh()->next_action)->toBe(['type' => 'redirect'])
        ->and(array_sum(app(RotateEncryptionAction::class)->execute()))->toBe(0);
});

it('stops at a value no key on the ring can read', function (): void {
    MethodModel::factory()->create();
    config()->set('box-office.encryption', ['key' => ROTATION_NEW_KEY, 'previous_keys' => [], 'index_key' => null]);

    expect(fn (): mixed => app(RotateEncryptionAction::class)->execute())->toThrow(DecryptException::class);
});
