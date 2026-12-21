<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\RefundStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Actions\RecoverOperationAction;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\RecoveryData;
use RefactorCircus\BoxOffice\Domains\Recovery\Enums\RecoveryOutcome;
use RefactorCircus\BoxOffice\Domains\Recovery\Exceptions\RecoveryRefusedException;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    Carbon::setTestNow('2026-12-18 11:00:00');
});

/**
 * @param  array<string, mixed>  $overrides
 */
function operationData(string $state, array $overrides = []): RecoveryData
{
    return RecoveryData::from([
        'apply' => true,
        'actor' => 'ops@example.com',
        'evidence' => 'Checked the gateway dashboard.',
        'expected_state' => $state,
        'workers_stopped' => true,
        ...$overrides,
    ]);
}

it('records a capture the gateway made, closing the authorisation', function (): void {
    $payment = PaymentModel::factory()->status(PaymentStatus::RequiresCapture)->amount(5000)->create(['amount_capturable_minor' => 5000]);
    $capture = CaptureModel::factory()->create(['payment_id' => $payment->id, 'amount_minor' => 5000, 'status' => CaptureStatus::Unknown]);
    Carbon::setTestNow('2026-12-18 12:00:00');

    $report = app(RecoverOperationAction::class)->execute($capture, operationData('unknown', ['confirmed_present' => true, 'remote_reference' => 'CAP-PSP']));

    expect($report->outcome())->toBe(RecoveryOutcome::Applied)
        ->and($capture->refresh()->status)->toBe(CaptureStatus::Succeeded)
        ->and($capture->reference)->toBe('CAP-PSP')
        ->and($payment->refresh()->amount_captured_minor)->toBe(5000)
        ->and($payment->status)->toBe(PaymentStatus::Succeeded)
        ->and($report->recovery->subject_id)->toBe($capture->public_id)
        ->and($report->recovery->operation)->toBe('capture.present');

    $this->gateway->assertNotSent('capture');
});

it('fails a refund the gateway never made, freeing the amount', function (): void {
    $payment = PaymentModel::factory()->status(PaymentStatus::Succeeded)->amount(5000)->create(['amount_captured_minor' => 5000]);
    $refund = RefundModel::factory()->create(['payment_id' => $payment->id, 'amount_minor' => 2000, 'status' => RefundStatus::Pending]);
    Carbon::setTestNow('2026-12-18 12:00:00');

    app(RecoverOperationAction::class)->execute($refund, operationData('pending', ['confirmed_absent' => true]));

    expect($refund->refresh()->status)->toBe(RefundStatus::Failed)
        ->and($refund->failure_code)->toBe(RecoverOperationAction::ABSENT)
        ->and($payment->refresh()->amount_refunded_minor)->toBe(0);

    $this->gateway->assertNotSent('refund');
});

it('refuses a settled operation or one whose payment just changed', function (): void {
    $payment = PaymentModel::factory()->status(PaymentStatus::Succeeded)->create();
    $settled = RefundModel::factory()->create(['payment_id' => $payment->id, 'status' => RefundStatus::Succeeded]);
    $pending = RefundModel::factory()->create(['payment_id' => $payment->id, 'status' => RefundStatus::Pending]);
    Carbon::setTestNow('2026-12-18 12:00:00');

    expect(fn (): mixed => app(RecoverOperationAction::class)->execute($settled, operationData('succeeded', ['confirmed_absent' => true])))
        ->toThrow(RecoveryRefusedException::class, 'A refund in [succeeded] cannot be recovered');

    $payment->touch();

    expect(fn (): mixed => app(RecoverOperationAction::class)->execute($pending, operationData('pending', ['confirmed_absent' => true])))
        ->toThrow(RecoveryRefusedException::class, 'wait until');

    expect($pending->refresh()->status)->toBe(RefundStatus::Pending)
        ->and(RecoveryModel::query()->pluck('outcome')->all())->toBe(['refused', 'refused']);
});
