<?php

declare(strict_types=1);

use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CapturesPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Method\Mcp\Tools\DeletePaymentMethodTool;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\CancelPaymentTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\CapturePaymentTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\CreatePaymentTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\CreateRefundTool;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Mcp\BoxOfficeServer;
use RefactorCircus\BoxOffice\Support\Problems\Problem;
use RefactorCircus\BoxOffice\Tests\Feature\Operations\Operations;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use RefactorCircus\Keystone\Testing\FakePermissions;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    $this->payer = user();
    $this->method = Payments::method($this->payer);
});

/**
 * The create-payment-tool arguments for the payer's stored method.
 *
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function storedPayment(string $method, string $key = 'key-1', array $extra = []): array
{
    return ['payable_type' => 'invoice', 'payable' => ['invoices' => ['INV-1']], 'payment_method' => $method, 'idempotency_key' => $key, ...$extra];
}

/**
 * The names of the tools a fresh server context offers.
 *
 * @return list<string>
 */
function offeredTools(): array
{
    $tools = (new BoxOfficeServer(new FakeTransporter))->createContext()->tools();

    return array_values($tools->map(static fn (Tool $tool): string => $tool->name())->all());
}

it('pays with a stored method once per idempotency key, replaying the first answer', function (): void {
    $first = mcpToolAs($this->payer, CreatePaymentTool::class, storedPayment($this->method->public_id))
        ->assertOk()
        ->assertStructuredContentPath('data.status', 'succeeded')
        ->assertStructuredContentPath('data.method.id', $this->method->public_id);

    mcpToolAs($this->payer, CreatePaymentTool::class, storedPayment($this->method->public_id))
        ->assertOk()
        ->assertStructuredContentPath('data.id', mcpContent($first)['data']['id']);

    expect(PaymentModel::query()->count())->toBe(1);
    $this->gateway->assertAuthorizedTimes(1);

    $reused = mcpToolAs($this->payer, CreatePaymentTool::class, storedPayment($this->method->public_id, extra: ['payable' => ['invoices' => ['INV-2']]]))
        ->assertHasErrors();

    expect(mcpContent($reused)['type'])->toBe(Problem::TYPE_PREFIX.'idempotency_key_reused');
});

it('never takes card entry from an agent, and needs an idempotency key', function (): void {
    mcpToolAs($this->payer, CreatePaymentTool::class, storedPayment($this->method->public_id, extra: ['gateway_payload' => ['type' => 'scheme']]))
        ->assertHasErrors();
    mcpToolAs($this->payer, CreatePaymentTool::class, storedPayment($this->method->public_id, extra: ['card_number' => '4111111111111111']))
        ->assertHasErrors();
    mcpToolAs($this->payer, CreatePaymentTool::class, array_diff_key(storedPayment($this->method->public_id), ['idempotency_key' => true]))
        ->assertHasErrors();

    expect(PaymentModel::query()->count())->toBe(0);
});

it('refuses another payer\'s stored method, and lets the key be used again after', function (): void {
    $theirs = Payments::method(user());

    mcpToolAs($this->payer, CreatePaymentTool::class, storedPayment($theirs->public_id))->assertHasErrors();
    mcpToolAs($this->payer, CreatePaymentTool::class, storedPayment($this->method->public_id))->assertOk();
});

it('answers a declined payment as payment_declined with the payment', function (): void {
    $this->gateway->authorizeReturns(GatewayResult::refused('card_declined', 'Refused'));

    $declined = mcpToolAs($this->payer, CreatePaymentTool::class, storedPayment($this->method->public_id))
        ->assertHasErrors()
        ->assertStructuredContentPath('status', 402)
        ->assertStructuredContentPath('payment.status', 'failed');

    expect(mcpContent($declined)['type'])->toBe(Problem::TYPE_PREFIX.'payment_declined');
});

it('captures, cancels and refunds as the JSON API does', function (): void {
    $authorised = Operations::authorised($this->payer);

    mcpToolAs($this->payer, CapturePaymentTool::class, ['payment' => $authorised->public_id, 'amount' => Operations::amount(500), 'idempotency_key' => 'capture-1'])
        ->assertOk()
        ->assertStructuredContentPath('data.amount', ['value' => 500, 'currency' => 'USD']);

    $other = Operations::authorised($this->payer, ['INV-2']);

    mcpToolAs($this->payer, CancelPaymentTool::class, ['payment' => $other->public_id, 'reason' => 'Ordered twice', 'idempotency_key' => 'cancel-1'])
        ->assertOk()
        ->assertStructuredContentPath('data.status', 'canceled');

    $paid = Operations::paid($this->payer, ['INV-3']);

    mcpToolAs($this->payer, CreateRefundTool::class, ['payment' => $paid->public_id, 'reason' => 'requested_by_customer', 'idempotency_key' => 'refund-1'])
        ->assertOk()
        ->assertStructuredContentPath('data.amount', ['value' => 99, 'currency' => 'USD']);

    mcpToolAs($this->payer, CreateRefundTool::class, ['payment' => $paid->public_id, 'amount' => Operations::amount(1), 'idempotency_key' => 'refund-2'])
        ->assertHasErrors();
});

it('removes a stored method, replaying the removal under the same key', function (): void {
    mcpToolAs($this->payer, DeletePaymentMethodTool::class, ['method' => $this->method->public_id, 'idempotency_key' => 'remove-1'])
        ->assertOk()
        ->assertStructuredContentPath('data.id', $this->method->public_id);

    mcpToolAs($this->payer, DeletePaymentMethodTool::class, ['method' => $this->method->public_id, 'idempotency_key' => 'remove-1'])->assertOk();
    mcpToolAs($this->payer, DeletePaymentMethodTool::class, ['method' => $this->method->public_id, 'idempotency_key' => 'remove-2'])
        ->assertHasErrors(['Not found.']);

    expect(MethodModel::query()->count())->toBe(0);
});

it('applies the payment policy to writes', function (): void {
    $payment = Operations::authorised($this->payer);
    config()->set('box-office.authorization.enabled', true);
    // Sees every payment, but may not capture them.
    $stranger = user();
    FakePermissions::install()->grant($stranger, 'box-office.payments.view-any');

    mcpToolAs($stranger, CapturePaymentTool::class, ['payment' => $payment->public_id, 'idempotency_key' => 'capture-1'])
        ->assertHasErrors(['Unauthorized.']);

    expect($payment->captures()->count())->toBe(0);
});

it('offers the writes only while they are on and the default gateway can do them', function (): void {
    expect(offeredTools())->toContain('create-payment-tool', 'capture-payment-tool', 'create-refund-tool');

    $this->gateway->withoutCapability(CapturesPayments::class);

    expect(offeredTools())->not->toContain('capture-payment-tool')->toContain('create-refund-tool');

    config()->set('box-office.mcp.writes.enabled', false);

    expect(offeredTools())->not->toContain('create-payment-tool', 'create-refund-tool', 'cancel-payment-tool', 'delete-payment-method-tool')
        ->toContain('list-payments-tool', 'show-payment-tool');
});
