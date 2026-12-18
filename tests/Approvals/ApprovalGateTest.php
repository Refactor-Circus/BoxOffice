<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\CreatePaymentTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\CreateRefundTool;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Support\Approvals\ActionApprovals;
use RefactorCircus\BoxOffice\Tests\Feature\Operations\Operations;
use RefactorCircus\BoxOffice\Tests\Fixtures\Approvals\FakeCodeChannel;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use RefactorCircus\Guardian\Domains\TwoFactor\Contracts\OneTimeCodeChannel;
use RefactorCircus\Guardian\Facades\Approvals;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\Database\Factories\UserFactory;

beforeEach(function (): void {
    $this->channel = new FakeCodeChannel;
    app()->instance(OneTimeCodeChannel::class, $this->channel);

    $this->gateway = Payments::setUp();
    $this->payer = UserFactory::new()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'email_verified_at' => now()]);
    $this->method = Payments::method($this->payer, ['brand' => 'visa', 'last4' => '4242']);
});

it('registers an approval for each gated operation', function (): void {
    expect(Approvals::definitions())->toContain(...array_map(static fn (string $definition): string => $definition::KEY, ActionApprovals::DEFINITIONS));
});

it('asks the holder to approve an agent\'s payment, then makes it once with the code', function (): void {
    $arguments = ['payable_type' => 'invoice', 'payable' => ['invoices' => ['INV-1']], 'payment_method' => $this->method->public_id, 'idempotency_key' => 'pay-1'];

    $asked = mcpToolAs($this->payer, CreatePaymentTool::class, $arguments)
        ->assertHasErrors()
        ->assertStructuredContentPath('code', 'approval_required')
        ->assertStructuredContentPath('status', 403)
        ->assertStructuredContentPath('approval.action', 'box-office.payment.create');

    expect(PaymentModel::query()->count())->toBe(0)
        ->and($this->channel->lastLines())->toMatchArray(['Amount' => '12.50 USD', 'Payable' => 'Invoices', 'Payer' => 'Ada Lovelace', 'Method' => 'Visa •••• 4242']);

    // The same key again, now with the approval: the refusal released it.
    mcpToolAs($this->payer, CreatePaymentTool::class, [...$arguments, 'approval_id' => mcpContent($asked)['approval']['id'], 'approval_code' => $this->channel->lastCode()])
        ->assertOk()
        ->assertStructuredContentPath('data.status', 'succeeded');

    // And again: the stored answer replays, without asking afresh.
    mcpToolAs($this->payer, CreatePaymentTool::class, $arguments)->assertOk();

    expect(PaymentModel::query()->count())->toBe(1);
    $this->gateway->assertAuthorizedTimes(1);
});

it('answers a refund over the JSON API 403 approval_required, and runs it on retry with the same key', function (): void {
    $payment = Operations::paid($this->payer);
    $key = (string) Str::uuid();

    $asked = Operations::refund($this->payer, $payment, ['reason' => 'requested_by_customer'], $key)
        ->assertForbidden()
        ->assertJsonPath('code', 'approval_required')
        ->assertJsonPath('approval.summary.Amount', '12.50 USD');

    expect(RefundModel::query()->count())->toBe(0);

    Operations::refund($this->payer, $payment, ['reason' => 'requested_by_customer', 'approval_id' => $asked->json('approval.id'), 'approval_code' => $this->channel->lastCode()], $key)
        ->assertCreated()
        ->assertJsonPath('data.amount', ['value' => 1250, 'currency' => 'USD']);

    expect(RefundModel::query()->count())->toBe(1);
});

it('lets a refund under the currency\'s threshold through, and gates one at it', function (): void {
    config()->set('box-office.guardian.refund_threshold', ['usd' => 1000]);
    $payment = Operations::paid($this->payer);

    Operations::refund($this->payer, $payment, ['amount' => Operations::amount(999)])->assertCreated();

    $other = Operations::paid($this->payer, ['INV-2']);

    Operations::refund($this->payer, $other, ['amount' => Operations::amount(1000)])
        ->assertForbidden()
        ->assertJsonPath('code', 'approval_required');
});

it('gates staff capturing another payer\'s payment, not the payer capturing their own', function (): void {
    config()->set('box-office.guardian.refund_threshold', ['USD' => 1_000_000]);
    $payment = Operations::authorised($this->payer);
    $staff = UserFactory::new()->create(['email' => 'staff@example.com', 'email_verified_at' => now()]);
    config()->set('box-office.authorization.enabled', true);
    FakePermissions::install()->grant($staff, 'box-office.payments.capture')->grant($staff, 'box-office.payments.view-any');

    Operations::capture($staff, $payment, ['amount' => Operations::amount(500)])
        ->assertForbidden()
        ->assertJsonPath('code', 'approval_required')
        ->assertJsonPath('approval.summary.Payer', 'Ada Lovelace');

    expect($this->channel->sent[0]['destination'])->toStartWith('s');

    config()->set('box-office.authorization.enabled', false);

    Operations::capture($this->payer, $payment, ['amount' => Operations::amount(500)])->assertCreated();
});

it('runs every write ungated while the gate is off', function (): void {
    config()->set('box-office.guardian.enabled', false);
    $payment = Operations::paid($this->payer);

    Operations::refund($this->payer, $payment)->assertCreated();
    mcpToolAs($this->payer, CreateRefundTool::class, ['payment' => Operations::paid($this->payer, ['INV-2'])->public_id, 'idempotency_key' => 'refund-1'])->assertOk();

    expect($this->channel->sent)->toBe([]);
});
