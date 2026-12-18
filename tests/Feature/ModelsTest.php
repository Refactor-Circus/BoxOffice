<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Domains\Method\Enums\SetupStatus;
use RefactorCircus\BoxOffice\Domains\Method\Models\ConsentModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Domains\Payer\Events\CustomerCreatingEvent;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\ClaimModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentLineModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Exceptions\ImmutableRecordException;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Support\PublicId;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The lifecycle hooks fired for models of a class, in order of first firing.
 *
 * @param  class-string<Model>  $model
 * @return ArrayObject<int, string>
 */
function recordHooks(string $model): ArrayObject
{
    /** @var ArrayObject<int, string> $hooks */
    $hooks = new ArrayObject;

    Event::listen(ModelLifecycleEvent::class, function (ModelLifecycleEvent $event) use ($model, $hooks): void {
        if ($event->model() instanceof $model && ! in_array($event->hook(), (array) $hooks, true)) {
            $hooks->append($event->hook());
        }
    });

    return $hooks;
}

dataset('models', [
    'customer' => [CustomerModel::class, 'customers'],
    'method' => [MethodModel::class, 'methods'],
    'method setup' => [MethodSetupModel::class, 'method_setups'],
    'consent' => [ConsentModel::class, 'consents'],
    'payment' => [PaymentModel::class, 'payments'],
    'payment line' => [PaymentLineModel::class, 'payment_lines'],
    'claim' => [ClaimModel::class, 'claims'],
    'capture' => [CaptureModel::class, 'captures'],
    'refund' => [RefundModel::class, 'refunds'],
    'dispute' => [DisputeModel::class, 'disputes'],
    'idempotency key' => [IdempotencyKeyModel::class, 'idempotency_keys'],
    'gateway event' => [GatewayEventModel::class, 'gateway_events'],
    'follow-up' => [FollowUpModel::class, 'follow_ups'],
    'recovery' => [RecoveryModel::class, 'recoveries'],
]);

it('stores each model in its configured table on the package connection, through its factory', function (string $model, string $table): void {
    /** @var Model $record */
    $record = $model::factory()->create();

    expect($record->getTable())->toBe(Tables::name($table))
        ->and($record->getTable())->toBe('box_office_'.$table)
        ->and((new $model)->getConnectionName())->toBe(Tables::connection())
        ->and($record->exists)->toBeTrue()
        ->and($model::query()->count())->toBe(1);
})->with('models');

it('gives records with a public id a prefixed lowercase ULID, and routes bind by it', function (string $model, string $prefix): void {
    /** @var Model $record */
    $record = $model::factory()->create();

    expect(PublicId::matches($prefix, (string) $record->getAttribute('public_id')))->toBeTrue()
        ->and($record->getRouteKeyName())->toBe('public_id');
})->with([
    'customer' => [CustomerModel::class, 'cus'],
    'method' => [MethodModel::class, 'pm'],
    'method setup' => [MethodSetupModel::class, 'seti'],
    'payment' => [PaymentModel::class, 'pay'],
    'capture' => [CaptureModel::class, 'cap'],
    'refund' => [RefundModel::class, 're'],
    'dispute' => [DisputeModel::class, 'dp'],
    'gateway event' => [GatewayEventModel::class, 'evt'],
]);

it('keeps a public id it was given', function (): void {
    $customer = CustomerModel::factory()->create(['public_id' => 'cus_given']);

    expect($customer->public_id)->toBe('cus_given');
});

it('follows a renamed table and a dedicated connection', function (): void {
    config()->set('box-office.tables.payments', 'billing_payments');
    config()->set('box-office.database.connection', 'payments');

    $payment = new PaymentModel;

    expect($payment->getTable())->toBe('billing_payments')
        ->and($payment->getConnectionName())->toBe('payments');

    // The migrations roll back on the package connection after the test.
    config()->set('box-office.database.connection', null);
});

dataset('mutable models', [
    'customer' => [CustomerModel::class, fn (CustomerModel $customer) => $customer->reference = 'renamed'],
    'method setup' => [MethodSetupModel::class, fn (MethodSetupModel $setup) => $setup->status = SetupStatus::Succeeded],
    'payment' => [PaymentModel::class, fn (PaymentModel $payment) => $payment->failure_code = 'refused'],
    'payment line' => [PaymentLineModel::class, fn (PaymentLineModel $line) => $line->description = 'Changed'],
    'claim' => [ClaimModel::class, fn (ClaimModel $claim) => $claim->payable_key = 'INV-CHANGED'],
    'capture' => [CaptureModel::class, fn (CaptureModel $capture) => $capture->reference = 'PSP-1'],
    'refund' => [RefundModel::class, fn (RefundModel $refund) => $refund->reason = 'duplicate'],
    'dispute' => [DisputeModel::class, fn (DisputeModel $dispute) => $dispute->reason = 'not_received'],
    'idempotency key' => [IdempotencyKeyModel::class, fn (IdempotencyKeyModel $key) => $key->response_status = 201],
    'gateway event' => [GatewayEventModel::class, fn (GatewayEventModel $event) => $event->attempts = 1],
    'follow-up' => [FollowUpModel::class, fn (FollowUpModel $followUp) => $followUp->attempts = 1],
]);

it('fires an event for every lifecycle hook of each model', function (string $model, Closure $change): void {
    $hooks = recordHooks($model);

    /** @var Model $record */
    $record = $model::factory()->create();
    $change($record);
    $record->save();
    $model::query()->findOrFail($record->getKey());
    $record->replicate();
    $record->delete();

    expect((array) $hooks)->toEqualCanonicalizing([
        'retrieved', 'creating', 'created', 'updating', 'updated', 'saving', 'saved', 'deleting', 'deleted', 'replicating',
    ]);
})->with('mutable models');

it('fires the soft-delete events of a method', function (): void {
    $hooks = recordHooks(MethodModel::class);

    $method = MethodModel::factory()->create();
    $method->label = 'Work card';
    $method->save();
    MethodModel::query()->findOrFail($method->id);
    $method->replicate();
    $method->delete();
    $method->restore();
    $method->forceDelete();

    expect((array) $hooks)->toEqualCanonicalizing([
        'retrieved', 'creating', 'created', 'updating', 'updated', 'saving', 'saved', 'deleting', 'deleted',
        'restoring', 'restored', 'trashed', 'forceDeleting', 'forceDeleted', 'replicating',
    ]);
});

it('lets a creating listener stop a record being written', function (): void {
    Event::listen(CustomerCreatingEvent::class, fn (): bool => false);

    $customer = CustomerModel::factory()->make();
    $customer->save();

    expect($customer->exists)->toBeFalse()
        ->and(CustomerModel::query()->count())->toBe(0);
});

it('keeps consents and recoveries append-only', function (string $model, string $column): void {
    $hooks = recordHooks($model);

    /** @var Model $record */
    $record = $model::factory()->create();
    $original = $record->getAttribute($column);

    expect(fn () => $record->update([$column => 'changed']))->toThrow(ImmutableRecordException::class, 'append-only')
        ->and(fn () => $record->delete())->toThrow(ImmutableRecordException::class)
        ->and($model::query()->findOrFail($record->getKey())->getAttribute($column))->toBe($original)
        ->and($record->getAttribute('created_at'))->not->toBeNull()
        ->and($record->usesTimestamps() && $record->getUpdatedAtColumn() === null)->toBeTrue();

    $record->replicate();

    expect((array) $hooks)->toEqualCanonicalizing(['creating', 'created', 'saving', 'saved', 'updating', 'deleting', 'retrieved', 'replicating']);
})->with([
    'consent' => [ConsentModel::class, 'notice_version'],
    'recovery' => [RecoveryModel::class, 'outcome'],
]);

it('defaults a payment\'s merchant reference to its public id', function (): void {
    $payment = PaymentModel::factory()->create();
    $imported = PaymentModel::factory()->create(['merchant_reference' => 'INV-1001']);

    expect($payment->merchant_reference)->toBe($payment->public_id)
        ->and($imported->merchant_reference)->toBe('INV-1001');
});

it('gives a payment\'s amounts as Money in its currency', function (): void {
    $payment = PaymentModel::factory()->amount(1500, 'JPY')->create(['amount_captured_minor' => 500]);

    expect($payment->money()->equals(Money::of(1500, 'JPY')))->toBeTrue()
        ->and($payment->money('amount_captured_minor')->equals(Money::of(500, 'JPY')))->toBeTrue()
        ->and($payment->money('amount_refunded_minor')->isZero())->toBeTrue()
        ->and($payment->currency()->exponent())->toBe(0);
});

it('relates a payment to its customer, lines, claims and operations', function (): void {
    $payment = PaymentModel::factory()->create();
    PaymentLineModel::factory()->for($payment, 'payment')->create();
    ClaimModel::factory()->for($payment, 'payment')->create();
    CaptureModel::factory()->for($payment, 'payment')->create();
    RefundModel::factory()->for($payment, 'payment')->create();
    DisputeModel::factory()->for($payment, 'payment')->create();
    FollowUpModel::factory()->for($payment, 'payment')->create();

    $payment->refresh();

    expect($payment->customer?->payer_id)->toBe($payment->payer_id)
        ->and($payment->lines)->toHaveCount(1)
        ->and($payment->claims)->toHaveCount(1)
        ->and($payment->captures)->toHaveCount(1)
        ->and($payment->refunds)->toHaveCount(1)
        ->and($payment->disputes)->toHaveCount(1)
        ->and($payment->followUps)->toHaveCount(1)
        ->and($payment->lines->first()?->currency)->toBe($payment->currency);
});

it('makes records for a given payer', function (): void {
    $payer = user();

    $customer = CustomerModel::factory()->forPayer($payer)->create();

    expect($customer->payer_type)->toBe($payer->getMorphClass())
        ->and($customer->payer_id)->toBe((string) $payer->getKey());
});

it('keeps secrets out of a method\'s array and JSON forms', function (): void {
    $method = MethodModel::factory()->create(['billing_address' => ['line1' => '1 Main St'], 'network_transaction_reference' => 'NTR-1']);

    expect($method->toArray())->not->toHaveKeys(['token', 'token_hash', 'network_transaction_reference', 'billing_address'])
        ->and($method->toJson())->not->toContain('1 Main St')->not->toContain('NTR-1');
});
