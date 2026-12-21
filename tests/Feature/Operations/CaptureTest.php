<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CapturesPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayCapabilities;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\OperationResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\RecordCaptureResultAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CaptureResult;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Origin;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\ResultOutcome;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCapturedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentSucceededActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Tests\Feature\Operations\Operations;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\InvoicePayable;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use RefactorCircus\Keystone\Testing\FakePermissions;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    $this->payer = user();
});

it('captures everything capturable and closes the payment', function (): void {
    Event::fake([PaymentSucceededActionEvent::class, PaymentCapturedActionEvent::class]);
    $payment = Operations::authorised($this->payer);

    $response = Operations::capture($this->payer, $payment)
        ->assertCreated()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.origin', 'package')
        ->assertJsonPath('data.payment_id', $payment->public_id)
        ->assertJsonPath('data.amount', ['value' => 1250, 'currency' => 'USD']);

    $capture = CaptureModel::query()->where('public_id', $response->json('data.id'))->firstOrFail();
    $payment->refresh();

    expect($payment->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->amount_captured_minor)->toBe(1250)
        ->and($payment->amount_capturable_minor)->toBe(0)
        ->and($capture->request_key)->not->toBeNull()
        ->and($capture->actor_id)->toBe((string) $this->payer->getKey())
        ->and(InvoicePayable::called())->toBe(['reserve', 'secured', 'captured']);

    $this->gateway->assertCaptured(fn (string $reference, Money $amount, bool $final, string $key): bool => $reference === $payment->reference
        && $amount->minor === 1250
        && $key === $capture->public_id);

    Event::assertDispatched(PaymentSucceededActionEvent::class);
    Event::assertDispatched(PaymentCapturedActionEvent::class, fn (PaymentCapturedActionEvent $event): bool => $event->capture->is($capture));
});

it('captures in parts until nothing is left', function (): void {
    $payment = Operations::authorised($this->payer);

    Operations::capture($this->payer, $payment, ['amount' => Operations::amount(500)])->assertCreated()->assertJsonPath('data.status', 'succeeded');

    expect($payment->refresh()->status)->toBe(PaymentStatus::RequiresCapture)
        ->and($payment->amount_captured_minor)->toBe(500)
        ->and($payment->amount_capturable_minor)->toBe(750);

    Operations::capture($this->payer, $payment, ['amount' => Operations::amount(750)])->assertCreated();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->amount_captured_minor)->toBe(1250)
        ->and($payment->captures()->count())->toBe(2);
});

it('releases the rest of the authorisation with a final capture', function (): void {
    $payment = Operations::authorised($this->payer);

    Operations::capture($this->payer, $payment, ['amount' => Operations::amount(500), 'final' => true])->assertCreated()->assertJsonPath('data.final', true);

    expect($payment->refresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->amount_captured_minor)->toBe(500)
        ->and($payment->amount_capturable_minor)->toBe(0);
});

it('closes the payment after one capture when the gateway takes only one', function (): void {
    $this->gateway->withCapabilities(new GatewayCapabilities(multipleCaptures: false));
    $payment = Operations::authorised($this->payer);

    Operations::capture($this->payer, $payment, ['amount' => Operations::amount(500)])->assertCreated();

    $this->gateway->assertCaptured(fn (string $reference, Money $amount, bool $final): bool => $final);

    expect($payment->refresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->amount_captured_minor)->toBe(500);
});

it('refuses to capture more than is capturable, in another currency, or a payment not waiting for capture', function (): void {
    $payment = Operations::authorised($this->payer);

    Operations::capture($this->payer, $payment, ['amount' => Operations::amount(1251)])
        ->assertUnprocessable()
        ->assertJsonPath('type', 'urn:box-office:problem:validation_error')
        ->assertJsonValidationErrorFor('amount', 'errors');

    Operations::capture($this->payer, $payment, ['amount' => Operations::amount(500, 'EUR')])
        ->assertUnprocessable()
        ->assertJsonPath('type', 'urn:box-office:problem:currency_mismatch');

    $paid = Operations::paid($this->payer, ['INV-2']);

    Operations::capture($this->payer, $paid)->assertUnprocessable()->assertJsonValidationErrorFor('payment', 'errors');

    $this->gateway->assertNotSent('capture');
    expect(CaptureModel::query()->count())->toBe(0);
});

it('counts a pending capture as taken, and settles it from the gateway\'s confirmation once', function (): void {
    $this->gateway->captureReturns(OperationResult::pending('CAP-1'));
    $payment = Operations::authorised($this->payer);

    Operations::capture($this->payer, $payment, ['amount' => Operations::amount(1000)])->assertCreated()->assertJsonPath('data.status', 'pending');
    Operations::capture($this->payer, $payment, ['amount' => Operations::amount(251)])->assertUnprocessable()->assertJsonValidationErrorFor('amount', 'errors');

    expect($payment->refresh()->amount_captured_minor)->toBe(0);

    $record = app(RecordCaptureResultAction::class);
    $capture = CaptureModel::query()->where('reference', 'CAP-1')->sole();

    expect($record->execute($payment, CaptureResult::succeeded('CAP-1'))->outcome)->toBe(ResultOutcome::Applied)
        ->and($record->execute($payment, CaptureResult::succeeded('CAP-1'))->outcome)->toBe(ResultOutcome::Repeated)
        ->and($payment->refresh()->amount_captured_minor)->toBe(1000)
        ->and($payment->amount_capturable_minor)->toBe(250)
        ->and($payment->status)->toBe(PaymentStatus::RequiresCapture)
        ->and($record->execute($payment, CaptureResult::unknown(), $capture)->outcome)->toBe(ResultOutcome::OutOfOrder);
});

it('records a capture the package never asked for as external', function (): void {
    $payment = Operations::authorised($this->payer);

    $recorded = app(RecordCaptureResultAction::class)->execute($payment, CaptureResult::succeeded('EXT-1', Money::of(1250, 'USD')));

    expect($recorded->outcome)->toBe(ResultOutcome::Applied)
        ->and($recorded->capture->origin)->toBe(Origin::External)
        ->and($recorded->capture->reference)->toBe('EXT-1')
        ->and($recorded->capture->request_key)->toBeNull()
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->amount_captured_minor)->toBe(1250);
});

it('keeps the authorisation when a capture fails, and takes a capture that later fails back off the total', function (): void {
    $this->gateway->captureReturns(OperationResult::failed('declined'));
    $payment = Operations::authorised($this->payer);

    Operations::capture($this->payer, $payment, ['amount' => Operations::amount(500)])
        ->assertCreated()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.failure_code', 'declined');

    expect($payment->refresh()->status)->toBe(PaymentStatus::RequiresCapture);

    $id = Operations::capture($this->payer, $payment, ['amount' => Operations::amount(500)])->assertCreated()->assertJsonPath('data.status', 'succeeded')->json('data.id');
    $capture = CaptureModel::query()->where('public_id', $id)->firstOrFail();

    app(RecordCaptureResultAction::class)->execute($payment, CaptureResult::failed('capture_failed', $capture->reference));

    expect($capture->refresh()->status)->toBe(CaptureStatus::Failed)
        ->and($payment->refresh()->amount_captured_minor)->toBe(0);
});

it('fails the capture and answers 503 when nothing reached the gateway', function (): void {
    $this->gateway->captureReturns(GatewayUnavailableException::notSent('fake'));
    $payment = Operations::authorised($this->payer);

    Operations::capture($this->payer, $payment)->assertStatus(503)->assertJsonPath('type', 'urn:box-office:problem:gateway_unavailable');

    expect(CaptureModel::query()->sole())
        ->status->toBe(CaptureStatus::Failed)
        ->failure_code->toBe('gateway_unavailable');
});

it('makes a capture whose answer was lost unknown', function (): void {
    $this->gateway->captureReturns(new RuntimeException('timeout'));
    $payment = Operations::authorised($this->payer);

    Operations::capture($this->payer, $payment)->assertCreated()->assertJsonPath('data.status', 'unknown');

    expect($payment->refresh()->status)->toBe(PaymentStatus::RequiresCapture);
});

it('captures once for a repeated Idempotency-Key', function (): void {
    $payment = Operations::authorised($this->payer);

    $first = Operations::capture($this->payer, $payment, ['amount' => Operations::amount(500)], 'capture-1')->assertCreated();
    $second = Operations::capture($this->payer, $payment, ['amount' => Operations::amount(500)], 'capture-1')->assertCreated();

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and($this->gateway->sent('capture'))->toHaveCount(1);
});

it('never captures twice for a key once its stored response has expired', function (): void {
    $payment = Operations::authorised($this->payer);

    $first = Operations::capture($this->payer, $payment, ['amount' => Operations::amount(500)], 'capture-2')->assertCreated();

    // The stored response is gone; the capture's request key still finds it.
    IdempotencyKeyModel::query()->delete();

    Operations::capture($this->payer, $payment, ['amount' => Operations::amount(500)], 'capture-2')
        ->assertCreated()
        ->assertJsonPath('data.id', $first->json('data.id'));

    expect($this->gateway->sent('capture'))->toHaveCount(1)
        ->and(CaptureModel::query()->count())->toBe(1)
        ->and($payment->refresh()->amount_captured_minor)->toBe(500);
});

it('answers operation_not_supported when the gateway cannot capture', function (): void {
    $this->gateway->withoutCapability(CapturesPayments::class);
    $payment = Operations::authorised($this->payer);

    Operations::capture($this->payer, $payment)
        ->assertUnprocessable()
        ->assertJsonPath('type', 'urn:box-office:problem:operation_not_supported')
        ->assertJsonPath('operation', 'captures_payments');

    expect(CaptureModel::query()->count())->toBe(0);
});

it('needs the capture ability', function (): void {
    $payment = Operations::authorised($this->payer);
    config()->set('box-office.authorization.enabled', true);
    $permissions = FakePermissions::install();
    $staff = user();
    $permissions->grant($staff, 'box-office.payments.capture');

    Operations::capture($this->payer, $payment)->assertForbidden();
    Operations::capture($staff, $payment)->assertCreated();
});
