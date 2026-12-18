<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\FollowUp\Actions\ExpireFollowUpLeasesAction;
use RefactorCircus\BoxOffice\Domains\FollowUp\Actions\RecordFollowUpOutcomeAction;
use RefactorCircus\BoxOffice\Domains\FollowUp\Data\FollowUpOutcome;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-18 12:00:00');
});

it('turns sending follow-ups whose lease expired into unknown, never into a retry', function (): void {
    $expired = FollowUpModel::factory()->create(['state' => FollowUpState::Sending, 'attempts' => 1, 'attempt_id' => 'A1', 'lease_expires_at' => now()->subSecond()]);
    $leased = FollowUpModel::factory()->create(['state' => FollowUpState::Sending, 'attempts' => 1, 'attempt_id' => 'A2', 'lease_expires_at' => now()->addMinute()]);

    expect(app(ExpireFollowUpLeasesAction::class)->execute())->toBe(1)
        ->and($expired->refresh()->state)->toBe(FollowUpState::Unknown)
        ->and($expired->error_code)->toBe(ExpireFollowUpLeasesAction::LEASE_EXPIRED)
        ->and($expired->attempts)->toBe(1)
        ->and($expired->lease_expires_at)->toBeNull()
        ->and($leased->refresh()->state)->toBe(FollowUpState::Sending);
});

it('still lets the expired attempt\'s own answer land, but no other', function (): void {
    $followUp = FollowUpModel::factory()->create(['state' => FollowUpState::Sending, 'attempts' => 1, 'attempt_id' => 'A1', 'lease_expires_at' => now()->subSecond()]);
    app(ExpireFollowUpLeasesAction::class)->execute();

    $record = app(RecordFollowUpOutcomeAction::class);

    expect($record->execute($followUp->refresh(), FollowUpOutcome::delivered('R'), 'A0')->state)->toBe(FollowUpState::Unknown)
        ->and($record->execute($followUp->refresh(), FollowUpOutcome::delivered('R'), 'A1')->state)->toBe(FollowUpState::Delivered)
        ->and($followUp->refresh()->receipt)->toBe('R');
});
