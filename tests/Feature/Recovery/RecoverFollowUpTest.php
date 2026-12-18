<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use RefactorCircus\BoxOffice\Domains\FollowUp\Actions\RecordFollowUpOutcomeAction;
use RefactorCircus\BoxOffice\Domains\FollowUp\Data\FollowUpOutcome;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Jobs\DeliverFollowUpJob;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Actions\RecoverFollowUpAction;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\RecoveryData;
use RefactorCircus\BoxOffice\Domains\Recovery\Enums\RecoveryOutcome;
use RefactorCircus\BoxOffice\Domains\Recovery\Exceptions\RecoveryRefusedException;
use RefactorCircus\BoxOffice\Tests\Fixtures\FollowUps\ScriptedFollowUp;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;

beforeEach(function (): void {
    Payments::setUp();
    config()->set('box-office.follow_ups.handlers', ['erp' => ScriptedFollowUp::class]);
    Carbon::setTestNow('2026-12-18 11:00:00');
    $this->followUp = FollowUpModel::factory()->create(['name' => 'erp', 'state' => FollowUpState::Unknown, 'attempts' => 3, 'attempt_id' => 'A3', 'error_code' => 'lease_expired']);
    Carbon::setTestNow('2026-12-18 12:00:00');
});

/**
 * @param  array<string, mixed>  $overrides
 */
function followUpData(array $overrides = []): RecoveryData
{
    return RecoveryData::from([
        'apply' => true,
        'actor' => 'ops@example.com',
        'evidence' => 'The ERP has no invoice for this payment.',
        'expected_state' => 'unknown',
        'workers_stopped' => true,
        'confirmed_absent' => true,
        ...$overrides,
    ]);
}

it('sends a follow-up confirmed absent again, from scratch, once the recovery commits', function (): void {
    Bus::fake([DeliverFollowUpJob::class]);

    $report = app(RecoverFollowUpAction::class)->execute($this->followUp, followUpData());

    $followUp = $this->followUp->refresh();

    expect($report->outcome())->toBe(RecoveryOutcome::Applied)
        ->and($report->recovery->subject_type)->toBe('follow_up')
        ->and($report->recovery->subject_id)->toBe($followUp->payment->public_id.':erp')
        ->and($followUp->state)->toBe(FollowUpState::Pending)
        ->and($followUp->attempts)->toBe(0)
        ->and($followUp->attempt_id)->toBeNull()
        ->and($followUp->error_code)->toBe(RecoverFollowUpAction::ABSENT);

    Bus::assertDispatched(DeliverFollowUpJob::class, fn (DeliverFollowUpJob $job): bool => $job->followUpId === $followUp->id);
});

it('records a follow-up confirmed present as delivered, so the old attempt cannot land late', function (): void {
    app(RecoverFollowUpAction::class)->execute($this->followUp, followUpData(['confirmed_absent' => false, 'confirmed_present' => true, 'remote_reference' => 'ERP-77']));

    $followUp = $this->followUp->refresh();

    expect($followUp->state)->toBe(FollowUpState::Delivered)
        ->and($followUp->receipt)->toBe('ERP-77')
        ->and(app(RecordFollowUpOutcomeAction::class)->execute($followUp, FollowUpOutcome::failed('late'), 'A3')->state)->toBe(FollowUpState::Delivered);
});

it('refuses a follow-up still being delivered', function (): void {
    $this->followUp->forceFill(['state' => FollowUpState::Sending])->saveQuietly();
    Carbon::setTestNow(now()->addHour());

    expect(fn (): mixed => app(RecoverFollowUpAction::class)->execute($this->followUp, followUpData(['expected_state' => 'sending'])))
        ->toThrow(RecoveryRefusedException::class, 'A follow-up in [sending] cannot be recovered');
});
