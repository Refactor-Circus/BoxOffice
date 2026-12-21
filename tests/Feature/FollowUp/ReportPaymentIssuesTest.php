<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use RefactorCircus\BoxOffice\Domains\FollowUp\Actions\ReportPaymentIssuesAction;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\Reconciliation;
use RefactorCircus\BoxOffice\Domains\FollowUp\Exceptions\PaymentRequiresAttentionException;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\RefundStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;

beforeEach(function (): void {
    Exceptions::fake();
    config()->set('box-office.recovery.report_after_minutes', 15);
    Carbon::setTestNow('2026-12-18 12:00:00');
});

function settledPayment(): int
{
    return PaymentModel::factory()->status(PaymentStatus::Succeeded)->create()->id;
}

/**
 * The issues reported so far, as "public id: issue".
 *
 * @return list<string>
 */
function reportedIssues(): array
{
    $issues = [];

    foreach (Exceptions::reported() as $exception) {
        if ($exception instanceof PaymentRequiresAttentionException) {
            $issues[] = $exception->publicId.': '.$exception->issue;
        }
    }

    sort($issues);

    return $issues;
}

it('reports what needs an operator, by public id and issue only', function (): void {
    Carbon::setTestNow('2026-12-18 11:30:00');
    $unknown = PaymentModel::factory()->status(PaymentStatus::Unknown)->create();
    $processing = PaymentModel::factory()->status(PaymentStatus::Processing)->create();
    $capture = CaptureModel::factory()->create(['payment_id' => settledPayment(), 'status' => CaptureStatus::Pending]);
    $refund = RefundModel::factory()->create(['payment_id' => settledPayment(), 'status' => RefundStatus::Unknown]);
    $followUp = FollowUpModel::factory()->create(['payment_id' => settledPayment(), 'name' => 'erp', 'state' => FollowUpState::Unknown]);
    $mismatch = FollowUpModel::factory()->create(['payment_id' => settledPayment(), 'name' => 'crm', 'state' => FollowUpState::Delivered, 'reconciliation' => Reconciliation::Mismatch]);
    $conflict = FollowUpModel::factory()->create(['payment_id' => settledPayment(), 'name' => 'mail', 'state' => FollowUpState::Delivered, 'reconciliation' => Reconciliation::NotFound]);
    $failed = FollowUpModel::factory()->create(['payment_id' => settledPayment(), 'name' => 'ledger', 'state' => FollowUpState::Failed]);
    Carbon::setTestNow('2026-12-18 12:00:00');
    $dispute = DisputeModel::factory()->create(['payment_id' => settledPayment(), 'status' => DisputeStatus::NeedsResponse, 'evidence_due_by' => now()->addDays(2)]);

    // Fresh, settled or far from due: nothing to report.
    PaymentModel::factory()->status(PaymentStatus::Processing)->create();
    PaymentModel::factory()->status(PaymentStatus::Succeeded)->create();
    CaptureModel::factory()->create(['payment_id' => settledPayment(), 'status' => CaptureStatus::Pending]);
    DisputeModel::factory()->create(['payment_id' => settledPayment(), 'status' => DisputeStatus::NeedsResponse, 'evidence_due_by' => now()->addDays(10)]);
    DisputeModel::factory()->create(['payment_id' => settledPayment(), 'status' => DisputeStatus::Won, 'evidence_due_by' => now()->addDay()]);
    FollowUpModel::factory()->create(['payment_id' => settledPayment(), 'name' => 'ok', 'state' => FollowUpState::Delivered, 'reconciliation' => Reconciliation::Matched]);

    expect(app(ReportPaymentIssuesAction::class)->execute())->toBe(9)
        ->and(reportedIssues())->toBe(collect([
            $unknown->public_id.': payment_unknown',
            $processing->public_id.': payment_processing',
            $capture->public_id.': capture_pending',
            $refund->public_id.': refund_unknown',
            $dispute->public_id.': dispute_evidence_due',
            $followUp->payment->public_id.': follow_up_unknown:erp',
            $mismatch->payment->public_id.': follow_up_mismatch:crm',
            $conflict->payment->public_id.': follow_up_conflict:mail',
            $failed->payment->public_id.': follow_up_failed:ledger',
        ])->sort()->values()->all());
});

it('reports each issue at most once a day', function (): void {
    PaymentModel::factory()->status(PaymentStatus::Unknown)->create();
    FollowUpModel::factory()->create(['payment_id' => settledPayment(), 'state' => FollowUpState::Unknown]);
    $report = app(ReportPaymentIssuesAction::class);

    expect($report->execute())->toBe(2)
        ->and($report->execute())->toBe(0);

    Carbon::setTestNow(now()->addHours(23));

    expect($report->execute())->toBe(0);

    Carbon::setTestNow(now()->addHours(2));

    expect($report->execute())->toBe(2);
});

it('keeps a follow-up\'s report checkpoint without touching updated_at', function (): void {
    Carbon::setTestNow('2026-12-18 11:00:00');
    $followUp = FollowUpModel::factory()->create(['payment_id' => settledPayment(), 'state' => FollowUpState::Failed]);
    Carbon::setTestNow('2026-12-18 12:00:00');

    app(ReportPaymentIssuesAction::class)->execute();

    $followUp->refresh();

    expect($followUp->updated_at?->toDateTimeString())->toBe('2026-12-18 11:00:00')
        ->and(array_keys($followUp->issue_reported_at ?? []))->toBe(['follow_up_failed'])
        ->and(Carbon::parse($followUp->issue_reported_at['follow_up_failed'] ?? '')->equalTo(now()))->toBeTrue();
});
