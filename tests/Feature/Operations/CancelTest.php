<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CancelsPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayCapabilities;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\OperationResult;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\RecordPaymentResultAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentResult;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCanceledActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCancelRequestedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Models\ClaimModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Services\DefaultCancelAuthorizer;
use RefactorCircus\BoxOffice\Tests\Feature\Operations\Operations;
use RefactorCircus\BoxOffice\Tests\Feature\Operations\RefusingCancelAuthorizer;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\InvoicePayable;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use RefactorCircus\Keystone\Testing\FakePermissions;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    $this->payer = user();
});

it('voids an authorised payment, releasing its claims', function (): void {
    Event::fake([PaymentCanceledActionEvent::class, PaymentCancelRequestedActionEvent::class]);
    $payment = Operations::authorised($this->payer);

    Operations::cancel($this->payer, $payment, ['reason' => 'requested_by_customer'])
        ->assertOk()
        ->assertJsonPath('data.status', 'canceled');

    $this->gateway->assertCancelled(fn (string $reference, string $key): bool => $reference === $payment->reference && $key === $payment->public_id.':cancel');

    expect($payment->refresh()->status)->toBe(PaymentStatus::Canceled)
        ->and($payment->cancellation_reason)->toBe('requested_by_customer')
        ->and($payment->amount_capturable_minor)->toBe(0)
        ->and(ClaimModel::query()->count())->toBe(0)
        ->and(InvoicePayable::called())->toBe(['reserve', 'secured', 'cancel']);

    Event::assertDispatched(PaymentCanceledActionEvent::class);
    Event::assertDispatched(PaymentCancelRequestedActionEvent::class);
});

it('waits for the gateway to confirm a pending void', function (): void {
    $this->gateway->cancelReturns(OperationResult::pending('CANCEL-1'));
    $payment = Operations::authorised($this->payer);

    Operations::cancel($this->payer, $payment, ['reason' => 'duplicate'])
        ->assertStatus(202)
        ->assertJsonPath('data.status', 'requires_capture');

    $payment->refresh();

    expect($payment->cancellation_reason)->toBe('duplicate')
        ->and(ClaimModel::query()->count())->toBe(1);

    app(RecordPaymentResultAction::class)->execute($payment, PaymentResult::canceled($payment->cancellation_reason));

    expect($payment->refresh()->status)->toBe(PaymentStatus::Canceled)
        ->and($payment->cancellation_reason)->toBe('duplicate')
        ->and(ClaimModel::query()->count())->toBe(0);
});

it('refuses to void a payment that is captured, partly captured or refused by the gateway', function (): void {
    $paid = Operations::paid($this->payer);

    Operations::cancel($this->payer, $paid)->assertUnprocessable()->assertJsonValidationErrorFor('payment', 'errors');

    $partly = Operations::authorised($this->payer, ['INV-2']);
    Operations::capture($this->payer, $partly, ['amount' => Operations::amount(100)])->assertCreated();

    Operations::cancel($this->payer, $partly)->assertUnprocessable()->assertJsonValidationErrorFor('payment', 'errors');
    $this->gateway->assertNotSent('cancel');

    $this->gateway->cancelReturns(OperationResult::failed('not_cancelable'));
    $refused = Operations::authorised($this->payer, ['INV-3']);

    Operations::cancel($this->payer, $refused, ['reason' => 'other'])->assertUnprocessable()->assertJsonValidationErrorFor('payment', 'errors');

    expect($refused->refresh()->status)->toBe(PaymentStatus::RequiresCapture)
        ->and($refused->cancellation_reason)->toBeNull();
});

it('voids a processing payment only where the gateway can', function (): void {
    $this->gateway->authorizeReturns(GatewayResult::pending('PSP-P1'), GatewayResult::pending('PSP-P2'));
    $first = Operations::paid($this->payer);

    Operations::cancel($this->payer, $first)->assertOk()->assertJsonPath('data.status', 'canceled');

    $this->gateway->withCapabilities(new GatewayCapabilities(cancelsProcessing: false));
    $second = Operations::paid($this->payer, ['INV-2']);

    Operations::cancel($this->payer, $second)->assertUnprocessable()->assertJsonValidationErrorFor('payment', 'errors');
});

it('cancels a payment the gateway never saw without asking it', function (): void {
    $payment = PaymentModel::factory()->forPayer($this->payer)->status(PaymentStatus::RequiresPaymentMethod)->create(['gateway' => 'fake']);

    Operations::cancel($this->payer, $payment)->assertOk()->assertJsonPath('data.status', 'canceled');

    $this->gateway->assertNotSent('cancel');
});

it('answers operation_not_supported when the gateway cannot void', function (): void {
    $this->gateway->withoutCapability(CancelsPayments::class);
    $payment = Operations::authorised($this->payer);

    Operations::cancel($this->payer, $payment)
        ->assertUnprocessable()
        ->assertJsonPath('type', 'urn:box-office:problem:operation_not_supported');

    expect($payment->refresh()->status)->toBe(PaymentStatus::RequiresCapture);
});

describe('with authorization on', function (): void {
    beforeEach(function (): void {
        $this->payment = Operations::authorised($this->payer);
        config()->set('box-office.authorization.enabled', true);
        $this->permissions = FakePermissions::install();
    });

    it('lets the payer void their own payment, and others only with the cancel ability', function (): void {
        $stranger = user();
        $staff = user();
        $this->permissions->grant($staff, 'box-office.payments.cancel');

        Operations::cancel($stranger, $this->payment)->assertForbidden();
        Operations::cancel($this->payer, $this->payment)->assertOk();

        expect(app(DefaultCancelAuthorizer::class)->allows($staff, $this->payment))->toBeTrue()
            ->and(app(DefaultCancelAuthorizer::class)->allows($stranger, $this->payment))->toBeFalse();
    });

    it('asks the bound CancelAuthorizer too', function (): void {
        config()->set('box-office.resolvers.cancel_authorizer', RefusingCancelAuthorizer::class);
        app()->forgetScopedInstances();

        Operations::cancel($this->payer, $this->payment)->assertForbidden();

        $this->gateway->assertNotSent('cancel');
    });
});
