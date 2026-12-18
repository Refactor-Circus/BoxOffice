<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RefundsPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayCapabilities;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\OperationResult;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\RecordRefundResultAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\RefundResult;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Origin;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\RefundStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\ResultOutcome;
use RefactorCircus\BoxOffice\Domains\Payment\Events\RefundFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\RefundSucceededActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Tests\Feature\Operations\Operations;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\InvoicePayable;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use RefactorCircus\Keystone\Testing\FakePermissions;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    $this->payer = user();
});

it('refunds everything captured, telling the payable and announcing a receipt', function (): void {
    Event::fake([RefundSucceededActionEvent::class]);
    $payment = Operations::paid($this->payer);

    $id = Operations::refund($this->payer, $payment, ['reason' => 'requested_by_customer', 'metadata' => ['ticket' => 'T-1']])
        ->assertCreated()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.amount', ['value' => 1250, 'currency' => 'USD'])
        ->assertJsonPath('data.reason', 'requested_by_customer')
        ->assertJsonPath('data.metadata', ['ticket' => 'T-1'])
        ->json('data.id');

    $refund = RefundModel::query()->where('public_id', $id)->sole();

    $this->gateway->assertRefunded(fn (string $reference, Money $amount, ?string $reason, string $key): bool => $reference === $payment->reference
        && $amount->minor === 1250
        && $reason === 'requested_by_customer'
        && $key === $refund->public_id);

    expect($payment->refresh()->amount_refunded_minor)->toBe(1250)
        ->and($payment->status)->toBe(PaymentStatus::Succeeded)
        ->and(InvoicePayable::called())->toContain('refunded');

    Event::assertDispatched(RefundSucceededActionEvent::class, fn (RefundSucceededActionEvent $event): bool => $event->refund->is($refund)
        && $event->receipt->paymentId === $payment->public_id);
});

it('refunds once for a repeated Idempotency-Key, even once its stored response has expired', function (): void {
    $payment = Operations::paid($this->payer);

    $first = Operations::refund($this->payer, $payment, ['amount' => Operations::amount(500)], 'refund-1')->assertCreated();
    $refund = RefundModel::query()->where('public_id', $first->json('data.id'))->sole();

    expect($refund->request_key)->toBeString()->not->toBe('');

    Operations::refund($this->payer, $payment, ['amount' => Operations::amount(500)], 'refund-1')
        ->assertCreated()
        ->assertJsonPath('data.id', $refund->public_id);

    // The stored response is gone; the refund's request key still finds it.
    IdempotencyKeyModel::query()->delete();

    Operations::refund($this->payer, $payment, ['amount' => Operations::amount(500)], 'refund-1')
        ->assertCreated()
        ->assertJsonPath('data.id', $refund->public_id);

    expect($this->gateway->sent('refund'))->toHaveCount(1)
        ->and(RefundModel::query()->count())->toBe(1)
        ->and($payment->refresh()->amount_refunded_minor)->toBe(500);
});

it('refunds in parts, and never more than captured less refunded', function (): void {
    $payment = Operations::paid($this->payer);

    Operations::refund($this->payer, $payment, ['amount' => Operations::amount(500)])->assertCreated();
    Operations::refund($this->payer, $payment, ['amount' => Operations::amount(751)])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('amount', 'errors');
    Operations::refund($this->payer, $payment)->assertCreated()->assertJsonPath('data.amount.value', 750);
    Operations::refund($this->payer, $payment, ['amount' => Operations::amount(1)])->assertUnprocessable();

    expect($payment->refresh()->amount_refunded_minor)->toBe(1250)
        ->and($payment->refunds()->count())->toBe(2);

    $this->actingAs($this->payer)->getJson("/box-office/payments/{$payment->public_id}/refunds")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.payment_id', $payment->public_id);
});

it('counts pending and unknown refunds as taken until they settle', function (): void {
    $this->gateway->refundReturns(OperationResult::pending('REF-1'), new RuntimeException('timeout'));
    $payment = Operations::paid($this->payer);

    Operations::refund($this->payer, $payment, ['amount' => Operations::amount(1000)])->assertCreated()->assertJsonPath('data.status', 'pending');
    $unknown = Operations::refund($this->payer, $payment, ['amount' => Operations::amount(200)])->assertCreated()->assertJsonPath('data.status', 'unknown')->json('data.id');
    Operations::refund($this->payer, $payment, ['amount' => Operations::amount(51)])->assertUnprocessable();

    $record = app(RecordRefundResultAction::class);

    expect($record->execute($payment, RefundResult::succeeded('REF-1'))->outcome)->toBe(ResultOutcome::Applied)
        ->and($record->execute($payment, RefundResult::succeeded('REF-1'))->outcome)->toBe(ResultOutcome::Repeated)
        ->and($record->execute($payment, RefundResult::failed('refused'), RefundModel::query()->where('public_id', $unknown)->sole())->outcome)->toBe(ResultOutcome::Applied)
        ->and($payment->refresh()->amount_refunded_minor)->toBe(1000);

    Operations::refund($this->payer, $payment)->assertCreated()->assertJsonPath('data.amount.value', 250);
});

it('records a refund the package never asked for as external', function (): void {
    $payment = Operations::paid($this->payer);

    $recorded = app(RecordRefundResultAction::class)->execute($payment, RefundResult::succeeded('EXT-R1', Money::of(300, 'USD'), 'dashboard'));

    expect($recorded->refund->origin)->toBe(Origin::External)
        ->and($recorded->refund->status)->toBe(RefundStatus::Succeeded)
        ->and($recorded->refund->amount_minor)->toBe(300)
        ->and($payment->refresh()->amount_refunded_minor)->toBe(300)
        ->and(InvoicePayable::called())->toContain('refunded');
});

it('announces a failed refund, and takes a reversed refund back off the total', function (): void {
    Event::fake([RefundFailedActionEvent::class]);
    $this->gateway->refundReturns(OperationResult::failed('insufficient_balance'));
    $payment = Operations::paid($this->payer);

    Operations::refund($this->payer, $payment)->assertCreated()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.failure_code', 'insufficient_balance');

    expect($payment->refresh()->amount_refunded_minor)->toBe(0);
    Event::assertDispatchedTimes(RefundFailedActionEvent::class, 1);

    $id = Operations::refund($this->payer, $payment, ['amount' => Operations::amount(400)])->assertCreated()->assertJsonPath('data.status', 'succeeded')->json('data.id');
    $refund = RefundModel::query()->where('public_id', $id)->sole();

    app(RecordRefundResultAction::class)->execute($payment, RefundResult::failed('reversed', $refund->reference));

    expect($payment->refresh()->amount_refunded_minor)->toBe(0)
        ->and($refund->refresh()->status)->toBe(RefundStatus::Failed);
    Event::assertDispatchedTimes(RefundFailedActionEvent::class, 2);
});

it('refunds only captured funds, in the payment\'s currency', function (): void {
    $authorised = Operations::authorised($this->payer);

    Operations::refund($this->payer, $authorised)->assertUnprocessable()->assertJsonValidationErrorFor('payment', 'errors');

    $paid = Operations::paid($this->payer, ['INV-2']);

    Operations::refund($this->payer, $paid, ['amount' => Operations::amount(100, 'EUR')])
        ->assertUnprocessable()
        ->assertJsonPath('type', 'urn:box-office:problem:currency_mismatch');
    Operations::refund($this->payer, $paid, ['reason' => 'changed_mind'])->assertUnprocessable()->assertJsonValidationErrorFor('reason', 'errors');

    $this->gateway->assertNotSent('refund');
});

it('refunds only the whole amount where the gateway takes no partial refunds', function (): void {
    $this->gateway->withCapabilities(new GatewayCapabilities(partialRefunds: false));
    $payment = Operations::paid($this->payer);

    Operations::refund($this->payer, $payment, ['amount' => Operations::amount(100)])->assertUnprocessable()->assertJsonValidationErrorFor('amount', 'errors');
    Operations::refund($this->payer, $payment)->assertCreated();
});

it('answers operation_not_supported when the gateway cannot refund', function (): void {
    $this->gateway->withoutCapability(RefundsPayments::class);
    $payment = Operations::paid($this->payer);

    Operations::refund($this->payer, $payment)
        ->assertUnprocessable()
        ->assertJsonPath('type', 'urn:box-office:problem:operation_not_supported');

    expect(RefundModel::query()->count())->toBe(0);
});

it('needs the refund ability to refund, and view on the payment to list refunds', function (): void {
    $payment = Operations::paid($this->payer);
    config()->set('box-office.authorization.enabled', true);
    $permissions = FakePermissions::install();
    $staff = user();
    $permissions->grant($staff, 'box-office.payments.refund');

    Operations::refund($this->payer, $payment)->assertForbidden();
    Operations::refund($staff, $payment)->assertCreated();

    $this->actingAs($this->payer)->getJson("/box-office/payments/{$payment->public_id}/refunds")->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs(user())->getJson("/box-office/payments/{$payment->public_id}/refunds")->assertForbidden();
});
