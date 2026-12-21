<?php

declare(strict_types=1);

use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\FollowUp\Actions\CheckFollowUpStatusAction;
use RefactorCircus\BoxOffice\Domains\FollowUp\Data\RemoteStatus;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\Reconciliation;
use RefactorCircus\BoxOffice\Domains\FollowUp\Jobs\CheckFollowUpStatusJob;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Tests\Fixtures\FollowUps\RecordingFollowUp;
use RefactorCircus\BoxOffice\Tests\Fixtures\FollowUps\StatusFollowUp;

beforeEach(function (): void {
    StatusFollowUp::reset();
    config()->set('box-office.follow_ups.handlers', ['erp' => StatusFollowUp::class, 'receipt' => RecordingFollowUp::class]);
    config()->set('box-office.follow_ups.status', ['enabled' => true, 'interval_minutes' => 5, 'max_attempts' => 24]);
    Carbon::setTestNow('2026-12-18 12:00:00');
});

/**
 * @param  array<string, mixed>  $attributes
 */
function checkedFollowUp(array $attributes = []): FollowUpModel
{
    return FollowUpModel::factory()->create(['name' => 'erp', 'state' => FollowUpState::Unknown, 'attempts' => 1, ...$attributes]);
}

function checkStatus(FollowUpModel $followUp): FollowUpModel
{
    return app(CheckFollowUpStatusAction::class)->execute($followUp);
}

function httpFailure(int $status): RequestException
{
    return new RequestException(new Response(new GuzzleHttp\Psr7\Response($status)));
}

it('settles an unknown follow-up the remote system holds, as delivered and matched', function (): void {
    $followUp = checkedFollowUp();
    StatusFollowUp::lookupUsing(fn (): RemoteStatus => new RemoteStatus('received', 'posted', final: true, receipt: $followUp->payment->public_id));

    $followUp = checkStatus($followUp);

    expect($followUp->state)->toBe(FollowUpState::Delivered)
        ->and($followUp->reconciliation)->toBe(Reconciliation::Matched)
        ->and($followUp->receipt)->toBe($followUp->payment->public_id)
        ->and($followUp->remote_delivery_state)->toBe('received')
        ->and($followUp->remote_processor_state)->toBe('posted')
        ->and($followUp->status_attempts)->toBe(1)
        ->and($followUp->checked_at?->equalTo(now()))->toBeTrue()
        ->and($followUp->status_next_at?->equalTo(now()->addMinutes(5)))->toBeTrue();
});

it('keeps checking a match whose remote state is not final', function (): void {
    $followUp = checkedFollowUp(['state' => FollowUpState::Delivered]);
    StatusFollowUp::lookupUsing(fn (): RemoteStatus => new RemoteStatus('received', 'queued', final: false, receipt: $followUp->payment->public_id));

    $followUp = checkStatus($followUp);

    expect($followUp->reconciliation)->toBe(Reconciliation::Pending)
        ->and(app(CheckFollowUpStatusAction::class)->isDue($followUp))->toBeFalse();

    Carbon::setTestNow(now()->addMinutes(5));

    expect(app(CheckFollowUpStatusAction::class)->isDue($followUp))->toBeTrue();
});

it('records nothing found as not_found and leaves the follow-up unknown', function (): void {
    $followUp = checkStatus(checkedFollowUp());

    expect($followUp->state)->toBe(FollowUpState::Unknown)
        ->and($followUp->reconciliation)->toBe(Reconciliation::NotFound)
        ->and($followUp->attempts)->toBe(1);
});

it('records a remote record of another payment as a mismatch and stops checking', function (): void {
    StatusFollowUp::lookupUsing(fn (): RemoteStatus => new RemoteStatus('received', receipt: 'pay_someone_else'));

    $followUp = checkStatus(checkedFollowUp());

    expect($followUp->state)->toBe(FollowUpState::Unknown)
        ->and($followUp->reconciliation)->toBe(Reconciliation::Mismatch);

    Carbon::setTestNow(now()->addHour());

    expect(app(CheckFollowUpStatusAction::class)->isDue($followUp))->toBeFalse();
});

it('tells a refused lookup from one that may pass', function (Closure $failure, Reconciliation $reconciliation): void {
    StatusFollowUp::lookupUsing(fn (): never => throw $failure());

    expect(checkStatus(checkedFollowUp())->reconciliation)->toBe($reconciliation);
})->with([
    'a 404 is permanent' => [fn (): RequestException => httpFailure(404), Reconciliation::Failed],
    'a 429 may pass' => [fn (): RequestException => httpFailure(429), Reconciliation::Unavailable],
    'a 503 may pass' => [fn (): RequestException => httpFailure(503), Reconciliation::Unavailable],
    'anything else may pass' => [fn (): RuntimeException => new RuntimeException('down'), Reconciliation::Unavailable],
]);

it('checks only follow-ups that are due', function (array $attributes): void {
    $followUp = checkStatus(checkedFollowUp($attributes));

    expect(StatusFollowUp::$lookups)->toBe(0)
        ->and($followUp->status_attempts)->toBe($attributes['status_attempts'] ?? 0);
})->with([
    'pending' => [['state' => FollowUpState::Pending]],
    'failed' => [['state' => FollowUpState::Failed]],
    'out of checks' => [['status_attempts' => 24]],
    'not yet' => [['status_next_at' => '2026-12-18 12:01:00']],
    'final answer' => [['reconciliation' => Reconciliation::Matched]],
    'a handler that cannot look up' => [['name' => 'receipt']],
]);

it('checks every due follow-up from the scheduled job only while status checks are on', function (): void {
    $due = checkedFollowUp();
    checkedFollowUp(['state' => FollowUpState::Pending]);

    config()->set('box-office.follow_ups.status.enabled', false);
    (new CheckFollowUpStatusJob)->handle(app(CheckFollowUpStatusAction::class));

    expect(StatusFollowUp::$lookups)->toBe(0);

    config()->set('box-office.follow_ups.status.enabled', true);
    (new CheckFollowUpStatusJob)->handle(app(CheckFollowUpStatusAction::class));

    expect(StatusFollowUp::$lookups)->toBe(1)
        ->and($due->refresh()->reconciliation)->toBe(Reconciliation::NotFound);
});
