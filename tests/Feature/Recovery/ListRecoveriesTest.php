<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\Keystone\Testing\FakePermissions;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-18 12:00:00');
    $this->staff = user();
});

/**
 * The recoveries' operations on a page of `GET recoveries`.
 *
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function recoveryOperations(array $query = []): array
{
    /** @var list<string> */
    return test()->actingAs(test()->staff)->getJson(route('box-office.recoveries.index', $query))->assertOk()->json('data.*.operation');
}

it('lists recovery runs across payments, newest first, as RecoveryResource', function (): void {
    $payment = PaymentModel::factory()->create();
    RecoveryModel::factory()->create(['operation' => 'older']);
    RecoveryModel::factory()->for($payment, 'payment')->create([
        'subject_type' => 'payment',
        'subject_id' => $payment->public_id,
        'operation' => 'payment.absent',
        'actor' => 'ops@example.com',
        'evidence' => 'Not in the gateway dashboard.',
        'previous_state' => ['status' => 'unknown'],
        'gateway_view' => ['status' => 'not_found'],
        'outcome' => 'applied',
        'keys' => ['k1'],
    ]);

    $this->actingAs($this->staff)->getJson(route('box-office.recoveries.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.1.operation', 'older')
        ->assertJsonPath('data.0', [
            'payment' => $payment->public_id,
            'subject_type' => 'payment',
            'subject_id' => $payment->public_id,
            'operation' => 'payment.absent',
            'actor' => 'ops@example.com',
            'evidence' => 'Not in the gateway dashboard.',
            'outcome' => 'applied',
            'previous_state' => ['status' => 'unknown'],
            'gateway_view' => ['status' => 'not_found'],
            'keys' => ['k1'],
            'created_at' => '2026-12-18T12:00:00+00:00',
        ]);
});

it('filters by payment and outcome', function (): void {
    $payment = PaymentModel::factory()->create();
    RecoveryModel::factory()->for($payment, 'payment')->create(['operation' => 'preview', 'outcome' => 'previewed']);
    RecoveryModel::factory()->for($payment, 'payment')->create(['operation' => 'apply', 'outcome' => 'applied']);
    RecoveryModel::factory()->create(['operation' => 'refuse', 'outcome' => 'refused']);

    expect(recoveryOperations(['payment' => $payment->public_id]))->toBe(['apply', 'preview'])
        ->and(recoveryOperations(['payment' => 'pay_missing']))->toBe([])
        ->and(recoveryOperations(['outcome' => 'refused']))->toBe(['refuse'])
        ->and(recoveryOperations(['outcome' => 'previewed', 'payment' => $payment->public_id]))->toBe(['preview'])
        ->and(recoveryOperations(['per_page' => 1, 'page' => 3]))->toBe(['preview']);

    $this->actingAs($this->staff)->getJson(route('box-office.recoveries.index', ['outcome' => 'nope']))->assertUnprocessable();
});

it('needs box-office.operations.view while authorization is on', function (): void {
    RecoveryModel::factory()->create();
    config()->set('box-office.authorization.enabled', true);
    $operator = user();
    FakePermissions::install()->grant($operator, 'box-office.operations.view');

    $this->actingAs($this->staff)->getJson(route('box-office.recoveries.index'))->assertForbidden();
    $this->actingAs($operator)->getJson(route('box-office.recoveries.index'))->assertOk()->assertJsonCount(1, 'data');
});
