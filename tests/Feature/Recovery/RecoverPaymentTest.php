<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RetrievesPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureMethod;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\ClaimModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Actions\RecoverPaymentAction;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\RecoveryData;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\RecoveryReport;
use RefactorCircus\BoxOffice\Domains\Recovery\Enums\RecoveryOutcome;
use RefactorCircus\BoxOffice\Domains\Recovery\Exceptions\RecoveryRefusedException;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\InvoicePayable;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    config()->set('box-office.recovery.quiet_minutes', 15);
    Carbon::setTestNow('2026-12-18 12:00:00');
});

/**
 * An unknown payment last changed an hour ago, holding a claim on INV-1.
 *
 * @param  array<string, mixed>  $attributes
 */
function stuckPayment(array $attributes = []): PaymentModel
{
    Carbon::setTestNow('2026-12-18 11:00:00');
    $payment = PaymentModel::factory()->status(PaymentStatus::Unknown)->create($attributes);
    ClaimModel::factory()->create(['payment_id' => $payment->id, 'payable_key' => 'INV-1']);
    Carbon::setTestNow('2026-12-18 12:00:00');

    return $payment;
}

/**
 * Everything `--apply` needs, confirming the gateway took nothing.
 *
 * @param  array<string, mixed>  $overrides
 */
function applyData(array $overrides = []): RecoveryData
{
    return RecoveryData::from([
        'apply' => true,
        'actor' => 'ops@example.com',
        'evidence' => 'Searched the gateway dashboard by merchant reference: no payment.',
        'expected_state' => 'unknown',
        'workers_stopped' => true,
        'confirmed_absent' => true,
        ...$overrides,
    ]);
}

function recoverPayment(PaymentModel $payment, RecoveryData $data): RecoveryReport
{
    return app(RecoverPaymentAction::class)->execute($payment, $data);
}

it('previews without changing anything, listing what applying needs, and records the run', function (): void {
    $payment = stuckPayment();

    $report = recoverPayment($payment, RecoveryData::from([]));

    expect($payment->refresh()->status)->toBe(PaymentStatus::Unknown)
        ->and($report->outcome())->toBe(RecoveryOutcome::Previewed)
        ->and($report->refusals)->toBe([
            'Give exactly one of --confirmed-absent or --confirmed-present.',
            'Applying needs --actor.',
            'Applying needs --evidence.',
            'Applying needs --expected-state.',
            'Applying needs --workers-stopped: stop the queue workers first.',
        ])
        ->and($report->gatewayView)->toMatchArray(['outcome' => 'not_found'])
        ->and(RecoveryModel::query()->sole()->only(['subject_type', 'subject_id', 'operation', 'outcome']))->toBe([
            'subject_type' => 'payment',
            'subject_id' => $payment->public_id,
            'operation' => 'payment.unconfirmed',
            'outcome' => 'previewed',
        ]);
});

it('fails a payment the gateway never took, releasing its claims, through the record action', function (): void {
    $payment = stuckPayment();

    $report = recoverPayment($payment, applyData());

    expect($payment->refresh()->status)->toBe(PaymentStatus::Failed)
        ->and($payment->failure_code)->toBe(RecoverPaymentAction::ABSENT)
        ->and(ClaimModel::query()->where('payment_id', $payment->id)->exists())->toBeFalse()
        ->and(InvoicePayable::called())->toBe(['fail'])
        ->and($report->outcome())->toBe(RecoveryOutcome::Applied)
        ->and($report->recovery->actor)->toBe('ops@example.com')
        ->and($report->recovery->previous_state['status'] ?? null)->toBe('unknown')
        ->and($report->recovery->gateway_view)->toMatchArray(['outcome' => 'not_found']);

    foreach (['authorize', 'confirm', 'capture', 'cancel', 'refund', 'setup'] as $operation) {
        $this->gateway->assertNotSent($operation);
    }
});

it('records a payment the gateway holds as authorised, with the gateway\'s reference', function (CaptureMethod $method, PaymentStatus $status): void {
    $payment = stuckPayment(['capture_method' => $method]);
    $this->gateway->retrieveReturns(GatewayResult::authorised('PSP-9'));

    recoverPayment($payment, applyData(['confirmed_absent' => false, 'confirmed_present' => true]));

    expect($payment->refresh()->status)->toBe($status)
        ->and($payment->reference)->toBe('PSP-9');
})->with([
    'automatic capture' => [CaptureMethod::Automatic, PaymentStatus::Succeeded],
    'manual capture' => [CaptureMethod::Manual, PaymentStatus::RequiresCapture],
]);

it('refuses an apply that a guard stops, records the refusal and changes nothing', function (array $overrides, string $reason): void {
    $payment = stuckPayment();

    try {
        recoverPayment($payment, applyData($overrides));
        $this->fail('The recovery was applied.');
    } catch (RecoveryRefusedException $exception) {
        expect($exception->report->refusals)->toContain($reason)
            ->and($exception->report->outcome())->toBe(RecoveryOutcome::Refused);
    }

    expect($payment->refresh()->status)->toBe(PaymentStatus::Unknown)
        ->and(ClaimModel::query()->where('payment_id', $payment->id)->count())->toBe(1)
        ->and(RecoveryModel::query()->sole()->outcome)->toBe('refused');
})->with([
    'no actor' => [['actor' => null], 'Applying needs --actor.'],
    'no evidence' => [['evidence' => null], 'Applying needs --evidence.'],
    'no expected state' => [['expected_state' => null], 'Applying needs --expected-state.'],
    'another expected state' => [['expected_state' => 'processing'], 'The payment is [unknown], not the expected [processing].'],
    'workers running' => [['workers_stopped' => false], 'Applying needs --workers-stopped: stop the queue workers first.'],
    'both confirmations' => [['confirmed_present' => true], 'Give exactly one of --confirmed-absent or --confirmed-present.'],
    'no confirmation' => [['confirmed_absent' => false], 'Give exactly one of --confirmed-absent or --confirmed-present.'],
]);

it('refuses a payment changed within the quiet period', function (): void {
    $payment = stuckPayment();
    $payment->touch();

    expect(fn (): mixed => recoverPayment($payment, applyData()))->toThrow(RecoveryRefusedException::class, 'wait until 15 minutes');

    Carbon::setTestNow(now()->addMinutes(16));

    expect(recoverPayment($payment, applyData())->outcome())->toBe(RecoveryOutcome::Applied);
});

it('refuses a payment in a state recoveries do not handle', function (): void {
    $payment = PaymentModel::factory()->status(PaymentStatus::Succeeded)->create(['updated_at' => now()->subHour()]);

    expect(fn (): mixed => recoverPayment($payment, applyData(['expected_state' => 'succeeded'])))
        ->toThrow(RecoveryRefusedException::class, 'cannot be recovered');
});

it('refuses a confirmation the gateway\'s own view contradicts', function (): void {
    $payment = stuckPayment();
    $this->gateway->retrieveReturns(GatewayResult::authorised('PSP-9'));

    expect(fn (): mixed => recoverPayment($payment, applyData()))
        ->toThrow(RecoveryRefusedException::class, 'The gateway reports the payment as [authorised], not absent.');

    expect($payment->refresh()->status)->toBe(PaymentStatus::Unknown);
});

it('goes on the operator\'s word alone when the driver cannot look payments up', function (): void {
    $this->gateway->withoutCapability(RetrievesPayments::class);
    $payment = stuckPayment();

    $report = recoverPayment($payment, applyData(['confirmed_absent' => false, 'confirmed_present' => true, 'remote_reference' => 'PSP-1']));

    expect($report->gatewayView)->toBeNull()
        ->and($report->recovery->gateway_view)->toBeNull()
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->reference)->toBe('PSP-1');

    $this->gateway->assertNotSent('retrieve');
});
