<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Queue;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\MethodSummary;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\OperationResult;
use RefactorCircus\BoxOffice\Domains\Method\Enums\SetupStatus;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Origin;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\RefundStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Actions\ProcessGatewayEventAction;
use RefactorCircus\BoxOffice\Domains\Webhook\Actions\ReconcileUnmatchedTokenEventsAction;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Jobs\ProcessGatewayEventJob;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Facades\BoxOffice;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\BoxOffice\Tests\Feature\Operations\Operations;
use RefactorCircus\BoxOffice\Tests\Feature\Webhook\Webhooks;
use RefactorCircus\BoxOffice\Tests\Fixtures\Methods\Methods;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\InvoicePayable;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    $this->payer = user();
});

describe('payments', function (): void {
    it('authorises a waiting payment and captures it at once', function (): void {
        $payment = Webhooks::processing($this->gateway, $this->payer);

        Webhooks::post(BoxOffice::fakeWebhook()->paymentAuthorised($payment->merchant_reference, $payment->money(), 'psp_1'))->assertOk();

        $event = Webhooks::latest();

        expect($event->status)->toBe(EventStatus::Processed)
            ->and($event->error_code)->toBeNull()
            ->and($event->attempts)->toBe(1)
            ->and($event->processed_at)->not->toBeNull()
            ->and($payment->refresh()->status)->toBe(PaymentStatus::Succeeded)
            ->and($payment->reference)->toBe('psp_1')
            ->and(InvoicePayable::called())->toContain('secured');
    });

    it('resolves an unknown payment when the gateway\'s webhook says it was authorised', function (): void {
        $this->gateway->authorizeReturns(GatewayResult::unknown());
        $payment = Operations::paid($this->payer);

        expect($payment->status)->toBe(PaymentStatus::Unknown);

        Webhooks::post(BoxOffice::fakeWebhook()->paymentAuthorised($payment->merchant_reference, $payment->money(), 'psp_late'))->assertOk();

        expect(Webhooks::latest()->status)->toBe(EventStatus::Processed)
            ->and($payment->refresh()->status)->toBe(PaymentStatus::Succeeded)
            ->and($payment->reference)->toBe('psp_late');
    });

    it('holds a manual-capture payment for capture', function (): void {
        $payment = Webhooks::processing($this->gateway, $this->payer, manual: true);

        Webhooks::post(BoxOffice::fakeWebhook()->paymentAuthorised($payment->merchant_reference, $payment->money(), 'psp_1'))->assertOk();

        expect($payment->refresh()->status)->toBe(PaymentStatus::RequiresCapture)
            ->and($payment->amount_capturable_minor)->toBe($payment->amount_minor);
    });

    it('fails a refused payment', function (): void {
        $payment = Webhooks::processing($this->gateway, $this->payer);

        Webhooks::post(BoxOffice::fakeWebhook()->paymentRefused($payment->merchant_reference, $payment->money(), 'psp_1'))->assertOk();

        expect(Webhooks::latest()->status)->toBe(EventStatus::Processed)
            ->and($payment->refresh()->status)->toBe(PaymentStatus::Failed)
            ->and($payment->failure_code)->toBe('refused');
    });

    it('ignores a late refusal for a payment already succeeded, and the same outcome again', function (): void {
        $payment = Operations::paid($this->payer);

        Webhooks::post(BoxOffice::fakeWebhook()->paymentRefused($payment->merchant_reference, $payment->money(), $payment->reference))->assertOk();

        expect(Webhooks::latest())
            ->status->toBe(EventStatus::Ignored)
            ->error_code->toBe('ignored_out_of_order');

        Webhooks::post(BoxOffice::fakeWebhook()->paymentAuthorised($payment->merchant_reference, $payment->money(), $payment->reference))->assertOk();

        expect(Webhooks::latest())
            ->status->toBe(EventStatus::Ignored)
            ->error_code->toBe('ignored_duplicate')
            ->and($payment->refresh()->status)->toBe(PaymentStatus::Succeeded);
    });

    it('stores a notification about another gateway payment as a mismatch', function (): void {
        $payment = Operations::paid($this->payer);

        Webhooks::post(BoxOffice::fakeWebhook()->paymentAuthorised($payment->merchant_reference, $payment->money(), 'psp_someone_else'))->assertOk();

        expect(Webhooks::latest())
            ->status->toBe(EventStatus::Mismatch)
            ->error_code->toBe('reference_mismatch');
    });

    it('refuses an amount, currency or merchant account that differs from the payment', function (string $differs, string $code): void {
        $payment = Webhooks::processing($this->gateway, $this->payer);

        $webhook = match ($differs) {
            'amount' => BoxOffice::fakeWebhook()->paymentAuthorised($payment->merchant_reference, Money::of($payment->amount_minor + 1, 'USD')),
            'currency' => BoxOffice::fakeWebhook()->paymentAuthorised($payment->merchant_reference, Money::of($payment->amount_minor, 'EUR')),
            default => BoxOffice::fakeWebhook()->account('OtherMerchant')->paymentAuthorised($payment->merchant_reference, $payment->money()),
        };

        Webhooks::post($webhook)->assertOk();

        expect(Webhooks::latest())
            ->status->toBe(EventStatus::Mismatch)
            ->error_code->toBe($code)
            ->and($payment->refresh()->status)->toBe(PaymentStatus::Processing);
    })->with([
        'amount' => ['amount', 'amount_mismatch'],
        'currency' => ['currency', 'currency_mismatch'],
        'merchant' => ['merchant', 'merchant_mismatch'],
    ]);

    it('holds a notification for a payment it does not know as unmatched', function (): void {
        Webhooks::post(BoxOffice::fakeWebhook()->paymentAuthorised('pay_01nobody', Money::of(100, 'USD')))->assertOk();

        expect(Webhooks::latest()->status)->toBe(EventStatus::Unmatched);
    });

    it('finishes a method setup waiting for its outcome', function (): void {
        $this->gateway->setupReturns(GatewayResult::pending());
        $setupId = Methods::setUp($this->payer, Methods::body())->assertAccepted()->json('data.id');
        $setup = MethodSetupModel::query()->where('public_id', $setupId)->sole();

        $webhook = BoxOffice::fakeWebhook()->paymentAuthorised($setupId, Money::of(0, 'USD'), 'psp_setup', 'tok_setup', $setup->customer->reference);

        Webhooks::post($webhook)->assertOk();

        expect(Webhooks::latest()->status)->toBe(EventStatus::Processed)
            ->and($setup->refresh()->status)->toBe(SetupStatus::Succeeded)
            ->and($setup->method_id)->not->toBeNull();

        // The same outcome again (another delivery id) changes nothing.
        Webhooks::post(BoxOffice::fakeWebhook()->paymentAuthorised($setupId, Money::of(0, 'USD'), 'psp_setup', 'tok_setup'))->assertOk();

        expect(Webhooks::latest())
            ->status->toBe(EventStatus::Ignored)
            ->error_code->toBe('ignored_duplicate')
            ->and(MethodModel::query()->count())->toBe(1);
    });
});

describe('captures', function (): void {
    it('completes a capture the package requested', function (): void {
        $payment = Operations::authorised($this->payer);
        $this->gateway->captureReturns(OperationResult::pending());
        $captureId = Operations::capture($this->payer, $payment)->assertCreated()->json('data.id');

        Webhooks::post(BoxOffice::fakeWebhook()->captureSucceeded((string) $payment->reference, $payment->money(), $captureId, 'psp_capture'))->assertOk();

        $capture = CaptureModel::query()->where('public_id', $captureId)->sole();

        expect(Webhooks::latest()->status)->toBe(EventStatus::Processed)
            ->and($capture->status)->toBe(CaptureStatus::Succeeded)
            ->and($capture->reference)->toBe('psp_capture')
            ->and($payment->refresh()->status)->toBe(PaymentStatus::Succeeded)
            ->and($payment->amount_captured_minor)->toBe($payment->amount_minor);
    });

    it('records a capture made outside the package as external', function (): void {
        $payment = Operations::authorised($this->payer);

        Webhooks::post(BoxOffice::fakeWebhook()->captureSucceeded((string) $payment->reference, Money::of(500, 'USD'), reference: 'psp_dashboard'))->assertOk();

        $capture = CaptureModel::query()->sole();

        expect(Webhooks::latest()->status)->toBe(EventStatus::Processed)
            ->and($capture->origin)->toBe(Origin::External)
            ->and($capture->amount_minor)->toBe(500)
            ->and($payment->refresh()->amount_captured_minor)->toBe(500);
    });

    it('stores a capture in another currency as a mismatch', function (): void {
        $payment = Operations::authorised($this->payer);

        Webhooks::post(BoxOffice::fakeWebhook()->captureSucceeded((string) $payment->reference, Money::of(500, 'EUR'), reference: 'psp_eur'))->assertOk();

        expect(Webhooks::latest())
            ->status->toBe(EventStatus::Mismatch)
            ->error_code->toBe('currency_mismatch')
            ->and(CaptureModel::query()->count())->toBe(0);
    });
});

describe('refunds', function (): void {
    it('completes a refund the package requested', function (): void {
        $payment = Operations::paid($this->payer);
        $this->gateway->refundReturns(OperationResult::pending());
        $refundId = Operations::refund($this->payer, $payment)->assertCreated()->json('data.id');

        Webhooks::post(BoxOffice::fakeWebhook()->refundSucceeded((string) $payment->reference, $payment->money(), $refundId, 'psp_refund'))->assertOk();

        expect(Webhooks::latest()->status)->toBe(EventStatus::Processed)
            ->and(RefundModel::query()->where('public_id', $refundId)->sole()->status)->toBe(RefundStatus::Succeeded)
            ->and($payment->refresh()->amount_refunded_minor)->toBe($payment->amount_minor);
    });

    it('records a refund made outside the package as external', function (): void {
        $payment = Operations::paid($this->payer);

        Webhooks::post(BoxOffice::fakeWebhook()->refundSucceeded((string) $payment->reference, Money::of(300, 'USD'), reference: 'psp_erp_refund'))->assertOk();

        $refund = RefundModel::query()->sole();

        expect(Webhooks::latest()->status)->toBe(EventStatus::Processed)
            ->and($refund->origin)->toBe(Origin::External)
            ->and($refund->status)->toBe(RefundStatus::Succeeded)
            ->and($payment->refresh()->amount_refunded_minor)->toBe(300);
    });
});

describe('cancellations', function (): void {
    it('cancels a payment once the gateway confirms the void', function (): void {
        $payment = Operations::authorised($this->payer);
        $this->gateway->cancelReturns(OperationResult::pending());
        Operations::cancel($this->payer, $payment, ['reason' => 'requested_by_customer'])->assertStatus(202);

        Webhooks::post(BoxOffice::fakeWebhook()->cancelled((string) $payment->reference))->assertOk();

        expect(Webhooks::latest()->status)->toBe(EventStatus::Processed)
            ->and($payment->refresh()->status)->toBe(PaymentStatus::Canceled);
    });

    it('keeps the payment when the gateway refuses the void', function (): void {
        $payment = Operations::authorised($this->payer);
        $this->gateway->cancelReturns(OperationResult::pending());
        Operations::cancel($this->payer, $payment, ['reason' => 'requested_by_customer'])->assertStatus(202);

        Webhooks::post(BoxOffice::fakeWebhook()->cancelled((string) $payment->reference, success: false))->assertOk();

        expect(Webhooks::latest()->status)->toBe(EventStatus::Processed)
            ->and($payment->refresh()->status)->toBe(PaymentStatus::RequiresCapture)
            ->and($payment->cancellation_reason)->toBeNull();
    });
});

describe('disputes', function (): void {
    it('opens a dispute and closes it when won', function (): void {
        $payment = Operations::paid($this->payer);

        Webhooks::post(BoxOffice::fakeWebhook()->disputeOpened((string) $payment->reference, $payment->money(), reference: 'dsp_1'))->assertOk();

        expect(Webhooks::latest()->status)->toBe(EventStatus::Processed)
            ->and(DisputeModel::query()->sole()->status)->toBe(DisputeStatus::NeedsResponse)
            ->and($payment->refresh()->amount_disputed_minor)->toBe($payment->amount_minor);

        Webhooks::post(BoxOffice::fakeWebhook()->disputeWon((string) $payment->reference, $payment->money(), reference: 'dsp_1'))->assertOk();

        expect(DisputeModel::query()->sole()->status)->toBe(DisputeStatus::Won)
            ->and($payment->refresh()->amount_disputed_minor)->toBe(0);
    });
});

describe('tokens', function (): void {
    it('updates and disables the stored method a token belongs to', function (): void {
        $method = Payments::method($this->payer, ['token' => 'tok_1', 'exp_month' => 1, 'exp_year' => 2027]);
        $reference = CustomerModel::query()->sole()->reference;

        Webhooks::post(BoxOffice::fakeWebhook()->tokenUpdated('tok_1', $reference, new MethodSummary(expiryMonth: 9, expiryYear: 2031)))->assertOk();

        expect(Webhooks::latest()->status)->toBe(EventStatus::Processed)
            ->and($method->refresh()->exp_year)->toBe(2031);

        Webhooks::post(BoxOffice::fakeWebhook()->tokenDisabled('tok_1', $reference))->assertOk();

        expect(Webhooks::latest()->status)->toBe(EventStatus::Processed)
            ->and($method->refresh()->isDisabled())->toBeTrue();

        Webhooks::post(BoxOffice::fakeWebhook()->tokenDisabled('tok_1', $reference))->assertOk();

        expect(Webhooks::latest())
            ->status->toBe(EventStatus::Ignored)
            ->error_code->toBe('ignored_no_change');
    });

    it('holds an unknown token as unmatched, then hands it over for reconciliation', function (): void {
        config()->set('box-office.tokens.reconciliation_hours', 24);

        Webhooks::post(BoxOffice::fakeWebhook()->tokenDisabled('tok_unknown', 'cus_01nobody'))->assertOk();
        $old = Webhooks::latest();

        $this->travel(23)->hours();
        Webhooks::post(BoxOffice::fakeWebhook()->tokenDisabled('tok_other', 'cus_01nobody'))->assertOk();
        $recent = Webhooks::latest();

        expect($old->status)->toBe(EventStatus::Unmatched);

        $this->travel(2)->hours();

        expect(app(ReconcileUnmatchedTokenEventsAction::class)->execute())->toBe(1)
            ->and($old->refresh()->status)->toBe(EventStatus::RequiresReconciliation)
            ->and($recent->refresh()->status)->toBe(EventStatus::Unmatched);
    });
});

it('marks a notification it does not handle unsupported', function (): void {
    Webhooks::post(BoxOffice::fakeWebhook()->notification(['category' => 'other', 'type' => 'report.available', 'success' => true]))->assertOk();

    expect(Webhooks::latest()->status)->toBe(EventStatus::Unsupported);
});

it('processes an event once, however often it is asked', function (): void {
    Queue::fake();
    $payment = Webhooks::processing($this->gateway, $this->payer);
    Webhooks::post(BoxOffice::fakeWebhook()->paymentAuthorised($payment->merchant_reference, $payment->money(), 'psp_1'))->assertOk();
    $event = Webhooks::latest();

    (new ProcessGatewayEventJob($event->id))->handle(app(ProcessGatewayEventAction::class));
    (new ProcessGatewayEventJob($event->id))->handle(app(ProcessGatewayEventAction::class));
    app(ProcessGatewayEventAction::class)->execute($event->refresh());

    expect($event->refresh()->status)->toBe(EventStatus::Processed)
        ->and($event->attempts)->toBe(1)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and(InvoicePayable::called())->toBe(['reserve', 'secured']);
});

it('marks a failing event failed and rethrows for the queue to retry', function (): void {
    $event = GatewayEventModel::factory()->create();
    Tables::db()->table(Tables::name('gateway_events'))->where('id', $event->id)->update(['payload' => 'not-encrypted']);

    expect(fn () => app(ProcessGatewayEventAction::class)->execute($event))->toThrow(Exception::class);

    expect($event->refresh())
        ->status->toBe(EventStatus::Failed)
        ->error_code->toBe('processing_error')
        ->attempts->toBe(1);

    // A retry processes a failed event again.
    expect(fn () => app(ProcessGatewayEventAction::class)->execute($event))->toThrow(Exception::class)
        ->and($event->refresh()->attempts)->toBe(2);
});

it('runs on the configured queue with five tries and growing backoff', function (): void {
    config()->set('box-office.queue', ['connection' => 'redis', 'queue' => 'payments']);

    $job = new ProcessGatewayEventJob(1);

    expect($job->connection)->toBe('redis')
        ->and($job->queue)->toBe('payments')
        ->and($job->tries)->toBe(5)
        ->and($job->backoff)->toBe([10, 30, 120, 300]);
});

it('skips a job whose event is gone', function (): void {
    (new ProcessGatewayEventJob(999))->handle(app(ProcessGatewayEventAction::class));

    expect(GatewayEventModel::query()->count())->toBe(0);
});
