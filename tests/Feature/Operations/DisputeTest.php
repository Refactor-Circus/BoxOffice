<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayNotification;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\RecordDisputeAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\DisputeNotice;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Events\DisputeClosedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\DisputeOpenedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\DisputeUpdatedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Exceptions\CurrencyMismatchException;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Tests\Feature\Operations\Operations;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use RefactorCircus\Keystone\Testing\FakePermissions;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    $this->payer = user();
    $this->payment = Operations::paid($this->payer);
});

it('opens, updates and closes a dispute, keeping the disputed amount', function (): void {
    Event::fake([DisputeOpenedActionEvent::class, DisputeUpdatedActionEvent::class, DisputeClosedActionEvent::class]);
    $record = app(RecordDisputeAction::class);
    $due = new DateTimeImmutable('2027-01-15 12:00:00');

    $dispute = $record->execute($this->payment, new DisputeNotice('DSP-1', DisputeStatus::NeedsResponse, Money::of(1250, 'USD'), 'fraud', $due));

    expect($dispute->status)->toBe(DisputeStatus::NeedsResponse)
        ->and($dispute->reason)->toBe('fraud')
        ->and($dispute->evidence_due_by?->toDateTimeImmutable()->getTimestamp())->toBe($due->getTimestamp())
        ->and($dispute->opened_at)->not->toBeNull()
        ->and($dispute->closed_at)->toBeNull()
        ->and($this->payment->refresh()->amount_disputed_minor)->toBe(1250);
    Event::assertDispatchedTimes(DisputeOpenedActionEvent::class, 1);

    $record->execute($this->payment, new DisputeNotice('DSP-1', DisputeStatus::UnderReview));

    expect($dispute->refresh()->status)->toBe(DisputeStatus::UnderReview)
        ->and($dispute->reason)->toBe('fraud')
        ->and($this->payment->refresh()->amount_disputed_minor)->toBe(1250);
    Event::assertDispatched(DisputeUpdatedActionEvent::class, fn (DisputeUpdatedActionEvent $event): bool => $event->previousStatus === DisputeStatus::NeedsResponse);

    $record->execute($this->payment, new DisputeNotice('DSP-1', DisputeStatus::Won));

    expect($dispute->refresh()->status)->toBe(DisputeStatus::Won)
        ->and($dispute->closed_at)->not->toBeNull()
        ->and($this->payment->refresh()->amount_disputed_minor)->toBe(0)
        ->and(DisputeModel::query()->count())->toBe(1);
    Event::assertDispatchedTimes(DisputeClosedActionEvent::class, 1);
});

it('records the same notice twice as one dispute and announces it once', function (): void {
    Event::fake([DisputeOpenedActionEvent::class, DisputeUpdatedActionEvent::class]);
    $notice = new DisputeNotice('DSP-2', DisputeStatus::NeedsResponse, Money::of(500, 'USD'));

    app(RecordDisputeAction::class)->execute($this->payment, $notice);
    app(RecordDisputeAction::class)->execute($this->payment, $notice);

    expect(DisputeModel::query()->count())->toBe(1)
        ->and($this->payment->refresh()->amount_disputed_minor)->toBe(500);
    Event::assertDispatchedTimes(DisputeOpenedActionEvent::class, 1);
    Event::assertNotDispatched(DisputeUpdatedActionEvent::class);
});

it('sums the open disputes of a payment, and reopens a closed one', function (): void {
    $record = app(RecordDisputeAction::class);

    $record->execute($this->payment, new DisputeNotice('DSP-A', DisputeStatus::NeedsResponse, Money::of(300, 'USD')));
    $record->execute($this->payment, new DisputeNotice('DSP-B', DisputeStatus::NeedsResponse, Money::of(200, 'USD')));
    $record->execute($this->payment, new DisputeNotice('DSP-A', DisputeStatus::Won));

    expect($this->payment->refresh()->amount_disputed_minor)->toBe(200);

    $dispute = $record->execute($this->payment, new DisputeNotice('DSP-A', DisputeStatus::NeedsResponse));

    expect($dispute->closed_at)->toBeNull()
        ->and($this->payment->refresh()->amount_disputed_minor)->toBe(500);
});

it('builds a notice from a gateway notification, and refuses an amount in another currency', function (): void {
    $notification = new GatewayNotification(
        category: EventCategory::Dispute,
        type: 'NOTIFICATION_OF_CHARGEBACK',
        dedupeKey: 'dedupe-1',
        success: true,
        occurredAt: new DateTimeImmutable('2026-12-01 10:00:00'),
        account: '',
        environment: 'test',
        payload: [],
        reference: 'DSP-N',
        originalReference: $this->payment->reference,
        amount: Money::of(1250, 'USD'),
        reason: 'Fraudulent',
        disputeStatus: DisputeStatus::NeedsResponse,
        respondBy: new DateTimeImmutable('2026-12-20 00:00:00'),
    );

    $dispute = app(RecordDisputeAction::class)->execute($this->payment, DisputeNotice::fromNotification($notification));

    expect($dispute->gateway_reference)->toBe('DSP-N')
        ->and($dispute->reason)->toBe('Fraudulent')
        ->and($dispute->opened_at?->toDateString())->toBe('2026-12-01')
        ->and($dispute->evidence_due_by?->toDateString())->toBe('2026-12-20');

    app(RecordDisputeAction::class)->execute($this->payment, new DisputeNotice('DSP-X', DisputeStatus::NeedsResponse, Money::of(100, 'EUR')));
})->throws(CurrencyMismatchException::class);

it('lists disputes for staff with the disputes ability, filtered, and shows them on the payment', function (): void {
    $other = Operations::paid($this->payer, ['INV-2']);
    app(RecordDisputeAction::class)->execute($this->payment, new DisputeNotice('DSP-1', DisputeStatus::NeedsResponse));
    app(RecordDisputeAction::class)->execute($other, new DisputeNotice('DSP-2', DisputeStatus::Lost));

    $this->actingAs($this->payer)->getJson('/box-office/payments/'.$this->payment->public_id)
        ->assertOk()
        ->assertJsonCount(1, 'data.disputes')
        ->assertJsonPath('data.disputes.0.reference', 'DSP-1')
        ->assertJsonPath('data.amount_disputed', ['value' => 1250, 'currency' => 'USD'])
        ->assertJsonCount(0, 'data.refunds')
        ->assertJsonCount(0, 'data.captures');

    config()->set('box-office.authorization.enabled', true);
    $permissions = FakePermissions::install();
    $staff = user();
    $permissions->grant($staff, 'box-office.disputes.view');

    $this->actingAs($this->payer)->getJson('/box-office/disputes')->assertForbidden();

    $this->actingAs($staff)->getJson('/box-office/disputes')->assertOk()->assertJsonCount(2, 'data');
    $this->actingAs($staff)->getJson('/box-office/disputes?status=lost')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.payment_id', $other->public_id);
    $this->actingAs($staff)->getJson('/box-office/disputes?currency=eur')->assertOk()->assertJsonCount(0, 'data');
});
