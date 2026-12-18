<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\Reconciliation;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\Keystone\Testing\FakePermissions;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-18 12:00:00');
    $this->staff = user();
});

/**
 * The follow-ups' names on a page of `GET follow-ups`.
 *
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function followUpNames(array $query = []): array
{
    /** @var list<string> */
    return test()->actingAs(test()->staff)->getJson(route('box-office.follow-ups.index', $query))->assertOk()->json('data.*.name');
}

it('lists follow-ups across payments, newest first, as FollowUpResource', function (): void {
    $payment = PaymentModel::factory()->create();
    FollowUpModel::factory()->create(['name' => 'older']);
    FollowUpModel::factory()->for($payment, 'payment')->create([
        'name' => 'erp',
        'state' => FollowUpState::Delivered,
        'attempts' => 2,
        'attempt_id' => 'secret-attempt',
        'attempted_at' => now()->subMinute(),
        'receipt' => 'R-1',
        'received_at' => now(),
        'reconciliation' => Reconciliation::Matched,
        'remote_delivery_state' => 'delivered',
        'remote_processor_state' => 'posted',
        'checked_at' => now(),
    ]);

    $this->actingAs($this->staff)->getJson(route('box-office.follow-ups.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.1.name', 'older')
        ->assertJsonPath('data.0', [
            'payment' => $payment->public_id,
            'name' => 'erp',
            'state' => 'delivered',
            'attempts' => 2,
            'attempted_at' => '2026-12-18T11:59:00+00:00',
            'lease_expires_at' => null,
            'error_code' => null,
            'receipt' => 'R-1',
            'received_at' => '2026-12-18T12:00:00+00:00',
            'reconciliation' => 'matched',
            'remote_delivery_state' => 'delivered',
            'remote_processor_state' => 'posted',
            'checked_at' => '2026-12-18T12:00:00+00:00',
            'status_next_at' => null,
            'created_at' => '2026-12-18T12:00:00+00:00',
            'updated_at' => '2026-12-18T12:00:00+00:00',
        ]);
});

it('filters by payment, state, name and needing attention', function (): void {
    $payment = PaymentModel::factory()->create();
    FollowUpModel::factory()->for($payment, 'payment')->create(['name' => 'receipt', 'state' => FollowUpState::Delivered]);
    FollowUpModel::factory()->for($payment, 'payment')->create(['name' => 'erp', 'state' => FollowUpState::Unknown]);
    FollowUpModel::factory()->create(['name' => 'erp', 'state' => FollowUpState::Failed]);
    FollowUpModel::factory()->create(['name' => 'crm', 'state' => FollowUpState::Pending]);

    expect(followUpNames(['payment' => $payment->public_id]))->toBe(['erp', 'receipt'])
        ->and(followUpNames(['payment' => 'pay_missing']))->toBe([])
        ->and(followUpNames(['state' => 'pending']))->toBe(['crm'])
        ->and(followUpNames(['name' => 'erp']))->toHaveCount(2)
        ->and(followUpNames(['needs_attention' => 1]))->toBe(['erp', 'erp'])
        ->and(followUpNames(['needs_attention' => 1, 'payment' => $payment->public_id]))->toBe(['erp'])
        ->and(followUpNames(['needs_attention' => 0]))->toHaveCount(4)
        ->and(followUpNames(['per_page' => 1, 'page' => 2]))->toBe(['erp']);

    $this->actingAs($this->staff)->getJson(route('box-office.follow-ups.index', ['state' => 'nope']))->assertUnprocessable();
    $this->actingAs($this->staff)->getJson(route('box-office.follow-ups.index', ['needs_attention' => 'maybe']))->assertUnprocessable();
});

it('needs box-office.operations.view while authorization is on', function (): void {
    FollowUpModel::factory()->create();
    config()->set('box-office.authorization.enabled', true);
    $operator = user();
    FakePermissions::install()->grant($operator, 'box-office.operations.view');

    $this->actingAs($this->staff)->getJson(route('box-office.follow-ups.index'))->assertForbidden();
    $this->actingAs($operator)->getJson(route('box-office.follow-ups.index'))->assertOk()->assertJsonCount(1, 'data');
});
