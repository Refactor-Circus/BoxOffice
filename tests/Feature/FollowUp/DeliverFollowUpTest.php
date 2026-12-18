<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use RefactorCircus\BoxOffice\Domains\FollowUp\Actions\DeliverFollowUpAction;
use RefactorCircus\BoxOffice\Domains\FollowUp\Data\FollowUpOutcome;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Jobs\DeliverFollowUpJob;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Tests\Fixtures\FollowUps\ScriptedFollowUp;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;

beforeEach(function (): void {
    Payments::setUp();
    ScriptedFollowUp::reset();
    config()->set('box-office.follow_ups.handlers', ['erp' => ScriptedFollowUp::class]);
    config()->set('box-office.follow_ups.lease_seconds', 300);
    config()->set('box-office.follow_ups.max_attempts', 3);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function pendingFollowUp(array $attributes = []): FollowUpModel
{
    return FollowUpModel::factory()->create(['name' => 'erp', ...$attributes]);
}

function deliverFollowUp(FollowUpModel $followUp): FollowUpModel
{
    return app(DeliverFollowUpAction::class)->execute($followUp);
}

it('claims a pending follow-up under a lease, delivers it outside the claim and keeps the receipt', function (): void {
    Carbon::setTestNow('2026-12-18 12:00:00');
    $followUp = pendingFollowUp();

    $delivered = deliverFollowUp($followUp);

    $seen = ScriptedFollowUp::deliveries()[0];

    expect($seen['state'])->toBe('sending')
        ->and($seen['attempts'])->toBe(1)
        ->and($seen['attempt_id'])->toBeString()
        ->and(Carbon::parse($seen['lease_expires_at'])->equalTo(Carbon::parse('2026-12-18 12:05:00')))->toBeTrue()
        ->and($delivered->state)->toBe(FollowUpState::Delivered)
        ->and($delivered->receipt)->toBe('RCPT-1')
        ->and($delivered->received_at?->equalTo(now()))->toBeTrue()
        ->and($delivered->lease_expires_at)->toBeNull()
        ->and($delivered->attempts)->toBe(1);
});

it('leases a slow follow-up for its timeout plus a minute', function (): void {
    Carbon::setTestNow('2026-12-18 12:00:00');
    ScriptedFollowUp::$timeout = 600;

    deliverFollowUp(pendingFollowUp());

    expect(Carbon::parse(ScriptedFollowUp::deliveries()[0]['lease_expires_at'])->equalTo(Carbon::parse('2026-12-18 12:11:00')))->toBeTrue();
});

it('applies each outcome', function (FollowUpOutcome $outcome, FollowUpState $state, int $attempts, ?string $code): void {
    ScriptedFollowUp::deliverUsing(fn (): FollowUpOutcome => $outcome);

    $followUp = deliverFollowUp(pendingFollowUp());

    expect($followUp->state)->toBe($state)
        ->and($followUp->attempts)->toBe($attempts)
        ->and($followUp->error_code)->toBe($code)
        ->and($followUp->lease_expires_at)->toBeNull();
})->with([
    'uncertain is unknown' => [fn (): FollowUpOutcome => FollowUpOutcome::uncertain('timeout'), FollowUpState::Unknown, 1, 'timeout'],
    'retryable is pending again' => [fn (): FollowUpOutcome => FollowUpOutcome::retryable('busy'), FollowUpState::Pending, 1, 'busy'],
    'failed is failed' => [fn (): FollowUpOutcome => FollowUpOutcome::failed('rejected'), FollowUpState::Failed, 1, 'rejected'],
    'parked is pending without counting' => [fn (): FollowUpOutcome => FollowUpOutcome::parked(), FollowUpState::Pending, 0, null],
]);

it('treats a thrown connection error as unknown, never as a retry', function (): void {
    Exceptions::fake();
    ScriptedFollowUp::deliverUsing(fn (): never => throw new ConnectionException('Connection timed out'));

    $followUp = deliverFollowUp(pendingFollowUp());

    expect($followUp->state)->toBe(FollowUpState::Unknown)
        ->and($followUp->error_code)->toBe(DeliverFollowUpAction::CONNECTION_ERROR);

    Exceptions::assertNothingReported();
});

it('treats anything else a handler throws as unknown and reports it', function (): void {
    Exceptions::fake();
    ScriptedFollowUp::deliverUsing(fn (): never => throw new RuntimeException('ERP said no'));

    $followUp = deliverFollowUp(pendingFollowUp());

    expect($followUp->state)->toBe(FollowUpState::Unknown)
        ->and($followUp->error_code)->toBe(DeliverFollowUpAction::DELIVERY_ERROR);

    Exceptions::assertReported(RuntimeException::class);
});

it('fails a follow-up that used up its attempts without delivering it', function (): void {
    $followUp = deliverFollowUp(pendingFollowUp(['attempts' => 3]));

    expect($followUp->state)->toBe(FollowUpState::Failed)
        ->and($followUp->error_code)->toBe(DeliverFollowUpAction::ATTEMPTS_EXHAUSTED)
        ->and(ScriptedFollowUp::deliveries())->toBe([]);
});

it('leaves a follow-up that is not pending alone', function (FollowUpState $state): void {
    $followUp = deliverFollowUp(pendingFollowUp(['state' => $state, 'attempt_id' => 'A1']));

    expect($followUp->state)->toBe($state)
        ->and($followUp->attempts)->toBe(0)
        ->and(ScriptedFollowUp::deliveries())->toBe([]);
})->with([FollowUpState::Sending, FollowUpState::Delivered, FollowUpState::Unknown, FollowUpState::Failed]);

it('drops a late outcome once the follow-up carries another attempt', function (): void {
    ScriptedFollowUp::deliverUsing(function (FollowUpModel $followUp): FollowUpOutcome {
        // The lease expired and a newer attempt took the follow-up meanwhile.
        FollowUpModel::query()->whereKey($followUp->id)->update(['attempt_id' => (string) Str::ulid()]);

        return FollowUpOutcome::failed('rejected');
    });

    $followUp = deliverFollowUp(pendingFollowUp());

    expect($followUp->state)->toBe(FollowUpState::Sending)
        ->and($followUp->error_code)->toBeNull();
});

it('queues one delivery job per new follow-up once the payment is secured and committed', function (): void {
    Bus::fake([DeliverFollowUpJob::class]);

    test()->actingAs(user())->postJson('/box-office/payments', Payments::body(), ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

    $followUp = FollowUpModel::query()->sole();

    Bus::assertDispatchedTimes(DeliverFollowUpJob::class, 1);
    Bus::assertDispatched(DeliverFollowUpJob::class, fn (DeliverFollowUpJob $job): bool => $job->followUpId === $followUp->id);
});

it('delivers through the job on a synchronous queue', function (): void {
    test()->actingAs(user())->postJson('/box-office/payments', Payments::body(), ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

    $followUp = FollowUpModel::query()->sole();

    expect($followUp->state)->toBe(FollowUpState::Delivered)
        ->and($followUp->payment)->toBeInstanceOf(PaymentModel::class);
});
