<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\ClaimModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\BoxOffice\Tests\Fixtures\FollowUps\RecordingFollowUp;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;

beforeEach(function (): void {
    Payments::setUp();
    Carbon::setTestNow('2026-12-18 11:00:00');
    $this->payment = PaymentModel::factory()->status(PaymentStatus::Unknown)->create();
    Carbon::setTestNow('2026-12-18 12:00:00');
});

it('previews a recovery with the gateway view and what applying needs', function (): void {
    $this->artisan('box-office:recover', ['kind' => 'payment', 'reference' => $this->payment->public_id, '--confirmed-absent' => true])
        ->expectsOutputToContain('Gateway outcome')
        ->expectsOutputToContain('Record payment '.$this->payment->public_id.' as failed')
        ->expectsOutputToContain('Apply would be refused: Applying needs --actor.')
        ->expectsOutputToContain('Preview only: nothing was applied')
        ->assertSuccessful();

    expect($this->payment->refresh()->status)->toBe(PaymentStatus::Unknown)
        ->and(RecoveryModel::query()->sole()->outcome)->toBe('previewed');
});

it('applies a recovery with every guard satisfied', function (): void {
    $this->artisan('box-office:recover', [
        'kind' => 'payment',
        'reference' => $this->payment->public_id,
        '--apply' => true,
        '--actor' => 'ops@example.com',
        '--evidence' => 'Not in the gateway dashboard.',
        '--expected-state' => 'unknown',
        '--workers-stopped' => true,
        '--confirmed-absent' => true,
    ])->expectsOutputToContain(': applied.')->assertSuccessful();

    expect($this->payment->refresh()->status)->toBe(PaymentStatus::Failed);
});

it('refuses an apply that misses a guard and says why', function (): void {
    $this->artisan('box-office:recover', ['kind' => 'payment', 'reference' => $this->payment->public_id, '--apply' => true, '--confirmed-absent' => true])
        ->expectsOutputToContain('Applying needs --workers-stopped')
        ->expectsOutputToContain('Nothing was applied (recorded as recovery #')
        ->assertFailed();

    expect($this->payment->refresh()->status)->toBe(PaymentStatus::Unknown)
        ->and(RecoveryModel::query()->sole()->outcome)->toBe('refused');
});

it('finds follow-ups by payment and name, and operations by public id', function (): void {
    config()->set('box-office.follow_ups.handlers', ['erp' => RecordingFollowUp::class]);
    $followUp = FollowUpModel::factory()->create(['payment_id' => $this->payment->id, 'name' => 'erp', 'state' => FollowUpState::Unknown]);
    $capture = CaptureModel::factory()->create(['payment_id' => $this->payment->id, 'status' => CaptureStatus::Pending]);

    $this->artisan('box-office:recover', ['kind' => 'follow-up', 'reference' => $this->payment->public_id.':erp'])->assertSuccessful();
    $this->artisan('box-office:recover', ['kind' => 'capture', 'reference' => $capture->public_id])->assertSuccessful();

    expect(RecoveryModel::query()->orderBy('id')->pluck('subject_type')->all())->toBe(['follow_up', 'capture'])
        ->and($followUp->refresh()->state)->toBe(FollowUpState::Unknown);
});

it('rejects an unknown kind or a missing record', function (array $arguments, int $exitCode): void {
    $this->artisan('box-office:recover', $arguments)->assertExitCode($exitCode);

    expect(RecoveryModel::query()->count())->toBe(0);
})->with([
    'unknown kind' => [['kind' => 'dispute', 'reference' => 'dp_1'], 2],
    'missing payment' => [['kind' => 'payment', 'reference' => 'pay_missing'], 1],
    'follow-up without a name' => [['kind' => 'follow-up', 'reference' => 'pay_missing'], 1],
]);

it('previews and then releases the named claims of a terminal payment', function (): void {
    $payment = PaymentModel::factory()->status(PaymentStatus::Canceled)->create();
    ClaimModel::factory()->create(['payment_id' => $payment->id, 'payable_key' => 'INV-1']);

    $this->artisan('box-office:release-claims', ['payment' => $payment->public_id, '--key' => ['INV-1']])
        ->expectsOutputToContain('Preview only: nothing was released')
        ->assertSuccessful();

    $this->artisan('box-office:release-claims', ['payment' => $payment->public_id, '--key' => ['INV-9'], '--apply' => true, '--actor' => 'ops', '--reason' => 'Re-issued.'])
        ->expectsOutputToContain('holds no claim on [INV-9]')
        ->assertFailed();

    $this->artisan('box-office:release-claims', ['payment' => $payment->public_id, '--key' => ['INV-1'], '--apply' => true, '--actor' => 'ops', '--reason' => 'Re-issued.'])
        ->expectsOutputToContain('Released (recovery #')
        ->assertSuccessful();

    expect(ClaimModel::query()->count())->toBe(0)
        ->and(RecoveryModel::query()->orderBy('id')->pluck('outcome')->all())->toBe(['previewed', 'refused', 'applied']);
});
