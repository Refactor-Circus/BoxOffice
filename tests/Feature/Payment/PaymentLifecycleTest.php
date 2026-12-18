<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CreatesSessions;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\ConfirmRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\NextAction;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\PaymentRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\NextActionType;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ConfirmPaymentAction;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ExpirePaymentSessionsAction;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\RecordPaymentResultAction;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ResolveUnknownPaymentsAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentResult;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\ResultOutcome;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCanceledActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCancelRequestedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCapturedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentRequiresCaptureActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentResultRecordedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentSucceededActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Models\ClaimModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\BoxOffice\Tests\Feature\Operations\Operations;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\InvoicePayable;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use Symfony\Component\HttpFoundation\Response;
use Workbench\App\Models\User;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    $this->payer = user();
});

/**
 * Start a payment over HTTP and return it.
 *
 * @param  array<string, mixed>  $extra
 */
function startPayment(User $payer, array $extra = [], string $type = 'invoice'): PaymentModel
{
    $response = test()->actingAs($payer)->postJson('/box-office/payments', Payments::body(type: $type, extra: $extra), ['Idempotency-Key' => (string) Str::uuid()]);

    return PaymentModel::query()->where('public_id', $response->json('data.id') ?? $response->json('payment.id'))->firstOrFail();
}

/**
 * @param  array<string, mixed>  $payload
 * @return TestResponse<Response>
 */
function confirmPayment(User $payer, PaymentModel $payment, array $payload = ['threeDSResult' => 'abc']): TestResponse
{
    return test()->actingAs($payer)->postJson("/box-office/payments/{$payment->public_id}/confirm", ['payload' => $payload], ['Idempotency-Key' => (string) Str::uuid()]);
}

function record(PaymentModel $payment, GatewayResult|PaymentResult $result): ResultOutcome
{
    return app(RecordPaymentResultAction::class)->execute($payment, $result)->outcome;
}

it('confirms a payment after 3-D Secure', function (): void {
    $this->gateway->authorizeReturns(GatewayResult::actionRequired(new NextAction(NextActionType::ThreeDsChallenge, ['token' => 'x']), 'PSP-1'));
    $payment = startPayment($this->payer);

    expect($payment->status)->toBe(PaymentStatus::RequiresAction)
        ->and(InvoicePayable::called())->toBe(['reserve']);

    confirmPayment($this->payer, $payment)
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.reference', 'PSP-1');

    $this->gateway->assertConfirmed(fn (ConfirmRequest $request, string $key): bool => $request->payload === ['threeDSResult' => 'abc']
        && $request->reference === 'PSP-1'
        && $key === ConfirmPaymentAction::idempotencyKey($payment, ['threeDSResult' => 'abc'])
        && strlen($key) <= 64
        && str_starts_with($key, $payment->public_id.':confirm:'));

    expect(InvoicePayable::called())->toBe(['reserve', 'secured']);
});

it('refuses to confirm a payment that is not waiting for an action', function (): void {
    $payment = startPayment($this->payer);

    confirmPayment($this->payer, $payment)
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('payment', 'errors');

    $this->gateway->assertNotSent('confirm');
});

it('puts a confirmation that never reached the gateway back to requires_action', function (): void {
    $this->gateway->authorizeReturns(GatewayResult::actionRequired(new NextAction(NextActionType::Redirect, ['url' => 'https://bank.example'])));
    $this->gateway->confirmReturns(GatewayUnavailableException::notSent('fake'));
    $payment = startPayment($this->payer);

    confirmPayment($this->payer, $payment)
        ->assertStatus(503)
        ->assertJsonPath('type', 'urn:box-office:problem:gateway_unavailable');

    expect($payment->refresh()->status)->toBe(PaymentStatus::RequiresAction)
        ->and($payment->next_action)->toMatchArray(['type' => 'redirect']);
});

it('declines a refused confirmation with 402', function (): void {
    $this->gateway->authorizeReturns(GatewayResult::actionRequired(new NextAction(NextActionType::Redirect, ['url' => 'https://bank.example'])));
    $this->gateway->confirmReturns(GatewayResult::refused('3ds_failed'));
    $payment = startPayment($this->payer);

    confirmPayment($this->payer, $payment)
        ->assertStatus(402)
        ->assertJsonPath('payment.failure.code', '3ds_failed');

    expect(ClaimModel::query()->count())->toBe(0);
});

it('moves a payment only forward, and ignores a result about another gateway payment', function (): void {
    $this->gateway->authorizeReturns(GatewayResult::pending('PSP-9'));
    $payment = startPayment($this->payer);

    expect(record($payment, PaymentResult::succeeded()))->toBe(ResultOutcome::Applied)
        ->and(record($payment, PaymentResult::processing()))->toBe(ResultOutcome::OutOfOrder)
        ->and(record($payment, PaymentResult::failed('late')))->toBe(ResultOutcome::OutOfOrder)
        ->and(record($payment, PaymentResult::succeeded()))->toBe(ResultOutcome::Repeated)
        ->and(record($payment, GatewayResult::refused('x', reference: 'PSP-OTHER')))->toBe(ResultOutcome::ReferenceMismatch)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and(InvoicePayable::called())->toBe(['reserve', 'secured']);
});

it('captures a held payment and calls the payable once', function (): void {
    $payment = startPayment($this->payer, type: 'manual');

    expect(record($payment, PaymentResult::succeeded()))->toBe(ResultOutcome::Applied)
        ->and($payment->refresh()->amount_capturable_minor)->toBe(0)
        ->and(InvoicePayable::called())->toBe(['reserve', 'secured', 'captured']);
});

it('rolls a transition back when a payable hook throws', function (): void {
    $this->gateway->authorizeReturns(GatewayResult::pending());
    $payment = startPayment($this->payer);
    InvoicePayable::$throwIn = ['secured'];

    expect(fn (): ResultOutcome => record($payment, PaymentResult::succeeded()))->toThrow(RuntimeException::class);

    expect($payment->refresh()->status)->toBe(PaymentStatus::Processing);
});

it('dispatches the outcome event after the outermost commit, and a throwing listener does not undo it', function (): void {
    $this->gateway->authorizeReturns(GatewayResult::pending());
    $payment = startPayment($this->payer);
    $seen = [];

    Event::listen(PaymentSucceededActionEvent::class, function (PaymentSucceededActionEvent $event) use (&$seen): void {
        $seen[] = $event->payment->status;

        throw new RuntimeException('listener failed');
    });

    Tables::db()->transaction(function () use ($payment, &$seen): void {
        record($payment, PaymentResult::succeeded());

        expect($seen)->toBe([]);
    });

    expect($seen)->toBe([PaymentStatus::Succeeded])
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Succeeded);
});

it('says what the result did in its finished event', function (): void {
    Event::fake([PaymentResultRecordedActionEvent::class]);
    $this->gateway->authorizeReturns(GatewayResult::pending());
    $payment = startPayment($this->payer);

    record($payment, PaymentResult::succeeded());
    record($payment, PaymentResult::processing());

    Event::assertDispatched(PaymentResultRecordedActionEvent::class, fn (PaymentResultRecordedActionEvent $event): bool => $event->outcome === ResultOutcome::OutOfOrder
        && $event->outcome->eventErrorCode() === 'ignored_out_of_order');
});

it('gives every payment event the status before and after what it announces', function (): void {
    Event::fake([
        PaymentRequiresCaptureActionEvent::class,
        PaymentSucceededActionEvent::class,
        PaymentCapturedActionEvent::class,
        PaymentCanceledActionEvent::class,
        PaymentCancelRequestedActionEvent::class,
        PaymentFailedActionEvent::class,
        PaymentResultRecordedActionEvent::class,
    ]);

    $moved = static fn (?PaymentStatus $before, PaymentStatus $after): Closure => static fn (object $event): bool => property_exists($event, 'payment')
        && $event->payment instanceof PaymentSnapshot
        && $event->payment->statusBefore === $before
        && $event->payment->status === $after;

    $captured = startPayment($this->payer, type: 'manual');
    Operations::capture($this->payer, $captured)->assertCreated();

    $canceled = startPayment($this->payer, ['payable' => ['invoices' => ['INV-2']]], 'manual');
    Operations::cancel($this->payer, $canceled)->assertOk();

    $this->gateway->authorizeReturns(GatewayResult::refused('refused'));
    startPayment($this->payer, ['payable' => ['invoices' => ['INV-3']]]);

    Event::assertDispatched(PaymentRequiresCaptureActionEvent::class, $moved(PaymentStatus::Processing, PaymentStatus::RequiresCapture));
    Event::assertDispatched(PaymentSucceededActionEvent::class, $moved(PaymentStatus::RequiresCapture, PaymentStatus::Succeeded));
    Event::assertDispatched(PaymentCapturedActionEvent::class, $moved(PaymentStatus::RequiresCapture, PaymentStatus::Succeeded));
    Event::assertDispatched(PaymentCanceledActionEvent::class, $moved(PaymentStatus::RequiresCapture, PaymentStatus::Canceled));
    Event::assertDispatched(PaymentCancelRequestedActionEvent::class, $moved(PaymentStatus::RequiresCapture, PaymentStatus::Canceled));
    Event::assertDispatched(PaymentFailedActionEvent::class, $moved(PaymentStatus::Processing, PaymentStatus::Failed));
    Event::assertDispatched(PaymentResultRecordedActionEvent::class, $moved(PaymentStatus::Processing, PaymentStatus::Failed));
});

it('resolves unknown payments by looking them up, leaving those the gateway cannot answer', function (): void {
    $this->gateway->authorizeReturns(new RuntimeException('timeout'), new RuntimeException('timeout'));
    $known = startPayment($this->payer, ['payable' => ['invoices' => ['INV-1']]]);
    $unanswered = startPayment($this->payer, ['payable' => ['invoices' => ['INV-2']]]);

    expect($known->status)->toBe(PaymentStatus::Unknown);

    $this->gateway->retrieveReturns(GatewayResult::authorised('PSP-5', $known->merchant_reference), null);

    // Too recent to look up yet.
    expect(app(ResolveUnknownPaymentsAction::class)->execute())->toBe(0);

    expect(app(ResolveUnknownPaymentsAction::class)->execute(Carbon::now()->addMinutes(3)))->toBe(1)
        ->and($known->refresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($known->reference)->toBe('PSP-5')
        ->and($unanswered->refresh()->status)->toBe(PaymentStatus::Unknown);

    $this->gateway->assertAuthorizedTimes(2);
});

it('opens a payment session, and expires it to release its claims', function (): void {
    $response = $this->actingAs($this->payer)
        ->postJson('/box-office/payments/sessions', ['payable_type' => 'invoice', 'payable' => ['invoices' => ['INV-1']], 'return_url' => 'https://shop.example.com/back'], ['Idempotency-Key' => 'sess-1'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'requires_payment_method')
        ->assertJsonStructure(['data' => ['session' => ['id', 'client_payload', 'expires_at']]]);

    $payment = PaymentModel::query()->sole();

    expect($response->json('data.session.id'))->toContain('sess')
        ->and(ClaimModel::query()->count())->toBe(1);

    $this->gateway->assertSessionCreated();

    expect(app(ExpirePaymentSessionsAction::class)->execute())->toBe(0)
        ->and(app(ExpirePaymentSessionsAction::class)->execute(Carbon::now()->addMinutes(61)))->toBe(1)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Canceled)
        ->and($payment->cancellation_reason)->toBe('session_expired')
        ->and(ClaimModel::query()->count())->toBe(0)
        ->and(InvoicePayable::called())->toBe(['reserve', 'cancel']);

    // A late webhook for the expired session cannot revive it.
    expect(record($payment, PaymentResult::succeeded()))->toBe(ResultOutcome::OutOfOrder);
});

it('refuses a session on a gateway without them', function (): void {
    $this->gateway->withoutCapability(CreatesSessions::class);

    $this->actingAs($this->payer)
        ->postJson('/box-office/payments/sessions', ['payable_type' => 'invoice', 'payable' => ['invoices' => ['INV-1']]], ['Idempotency-Key' => 'sess-2'])
        ->assertUnprocessable()
        ->assertJsonPath('type', 'urn:box-office:problem:operation_not_supported');

    expect(PaymentModel::query()->count())->toBe(0);
});

it('charges zero-decimal and three-decimal currencies in their own minor units', function (): void {
    startPayment($this->payer, type: 'yen');
    startPayment($this->payer, type: 'dinar');

    [$yen, $dinar] = PaymentModel::query()->orderBy('id')->get()->all();

    expect($yen->currency)->toBe('JPY')->and($yen->amount_minor)->toBe(1250)->and($yen->status)->toBe(PaymentStatus::Succeeded)
        ->and($dinar->currency)->toBe('KWD')->and($dinar->amount_minor)->toBe(1250)->and($dinar->status)->toBe(PaymentStatus::Succeeded);

    $this->actingAs($this->payer)->getJson("/box-office/payments/{$dinar->public_id}")
        ->assertJsonPath('data.amount', ['value' => 1250, 'currency' => 'KWD']);
});

it('converts to a gateway\'s own minor units, refusing an amount it cannot express', function (): void {
    $this->gateway->withMinorUnits('KWD', 2);

    startPayment($this->payer, type: 'dinar', extra: ['payable' => ['invoices' => ['INV-2']]]);

    $this->gateway->assertAuthorized(fn (PaymentRequest $request): bool => $request->amount->minor === 400);

    // 0.099 KWD has no two-digit form.
    $this->actingAs($this->payer)
        ->postJson('/box-office/payments', Payments::body(['INV-3'], type: 'dinar'), ['Idempotency-Key' => 'kwd-2'])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('payable', 'errors');
});

it('refuses a currency the gateway is not set up for', function (): void {
    config()->set('box-office.currencies.fake', ['USD']);

    $this->actingAs($this->payer)
        ->postJson('/box-office/payments', Payments::body(type: 'yen'), ['Idempotency-Key' => 'jpy-1'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.payable.0', 'Payments in JPY are not accepted.');

    $this->gateway->assertNothingSent();
});
