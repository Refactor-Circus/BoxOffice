<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Exceptions;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Exceptions\PaymentRequiresAttentionException;
use RefactorCircus\BoxOffice\Domains\FollowUp\Jobs\DeliverFollowUpJob;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ExpirePaymentSessionsAction;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Jobs\ProcessGatewayEventJob;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Tests\Fixtures\FollowUps\RecordingFollowUp;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    config()->set('box-office.follow_ups.handlers', ['erp' => RecordingFollowUp::class]);
    Exceptions::fake();
    Bus::fake([ProcessGatewayEventJob::class, DeliverFollowUpJob::class]);
});

it('runs every sweep step once', function (): void {
    Carbon::setTestNow('2026-12-18 11:00:00');
    $staleEvent = GatewayEventModel::factory()->create(['status' => EventStatus::Pending]);
    $staleFollowUp = FollowUpModel::factory()->create(['name' => 'erp', 'payment_id' => PaymentModel::factory()->status(PaymentStatus::Succeeded)]);
    $leased = FollowUpModel::factory()->create(['state' => FollowUpState::Sending, 'attempt_id' => 'A1', 'lease_expires_at' => '2026-12-18 11:05:00', 'payment_id' => PaymentModel::factory()->status(PaymentStatus::Succeeded)]);
    $unknown = PaymentModel::factory()->status(PaymentStatus::Unknown)->create();
    $session = PaymentModel::factory()->status(PaymentStatus::RequiresPaymentMethod)->create();
    $token = GatewayEventModel::factory()->create(['category' => EventCategory::Token, 'status' => EventStatus::Unmatched, 'created_at' => '2026-12-17 10:00:00']);

    Carbon::setTestNow('2026-12-18 12:00:00');
    $freshEvent = GatewayEventModel::factory()->create(['status' => EventStatus::Pending]);
    $freshFollowUp = FollowUpModel::factory()->create(['name' => 'erp', 'payment_id' => PaymentModel::factory()->status(PaymentStatus::Succeeded)]);
    $this->gateway->retrieveReturns(GatewayResult::authorised('PSP-1'));

    $this->artisan('box-office:dispatch-pending')
        ->expectsOutputToContain('Gateway events requeued')
        ->assertSuccessful();

    Bus::assertDispatchedTimes(ProcessGatewayEventJob::class, 1);
    Bus::assertDispatched(ProcessGatewayEventJob::class, fn (ProcessGatewayEventJob $job): bool => $job->eventId === $staleEvent->id);
    Bus::assertNotDispatched(ProcessGatewayEventJob::class, fn (ProcessGatewayEventJob $job): bool => $job->eventId === $freshEvent->id);
    Bus::assertDispatched(DeliverFollowUpJob::class, fn (DeliverFollowUpJob $job): bool => $job->followUpId === $staleFollowUp->id);
    Bus::assertNotDispatched(DeliverFollowUpJob::class, fn (DeliverFollowUpJob $job): bool => $job->followUpId === $freshFollowUp->id);

    // The resolved payment's own new follow-up went out after its commit.
    Bus::assertDispatched(DeliverFollowUpJob::class, fn (DeliverFollowUpJob $job): bool => FollowUpModel::query()->find($job->followUpId)?->payment_id === $unknown->id);

    expect($unknown->refresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($leased->refresh()->state)->toBe(FollowUpState::Unknown)
        ->and($session->refresh()->status)->toBe(PaymentStatus::Canceled)
        ->and($token->refresh()->status)->toBe(EventStatus::RequiresReconciliation);

    Exceptions::assertReported(fn (PaymentRequiresAttentionException $exception): bool => $exception->issue === 'follow_up_unknown:'.$leased->name);
});

it('runs the other steps when one fails, and then fails', function (): void {
    app()->bind(ExpirePaymentSessionsAction::class, fn (): never => throw new RuntimeException('sessions broke'));

    $this->artisan('box-office:dispatch-pending')
        ->expectsOutputToContain('Token events sent to reconciliation')
        ->assertFailed();

    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'sessions broke');
});
