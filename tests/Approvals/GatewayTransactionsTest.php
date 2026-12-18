<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\OperationResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\PaymentRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\CreatePaymentTool;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\BoxOffice\Tests\Feature\Operations\Operations;
use RefactorCircus\BoxOffice\Tests\Fixtures\Approvals\FakeCodeChannel;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use RefactorCircus\Guardian\Domains\Approval\Enums\ApprovalStatus;
use RefactorCircus\Guardian\Domains\Approval\Models\ApprovalModel;
use RefactorCircus\Guardian\Domains\TwoFactor\Contracts\OneTimeCodeChannel;
use Workbench\Database\Factories\UserFactory;

/*
 * AC 28 (B-10) with the approval gate on: Guardian's `Approvals::run()`
 * uses the approval and commits it, and only then does BoxOffice's work
 * call the gateway, outside any transaction of BoxOffice's or Guardian's.
 */

beforeEach(function (): void {
    $this->channel = new FakeCodeChannel;
    app()->instance(OneTimeCodeChannel::class, $this->channel);

    $this->gateway = Payments::setUp();
    $this->payer = UserFactory::new()->create(['email' => 'ada@example.com', 'email_verified_at' => now()]);
    $this->seen = new ArrayObject;
});

/**
 * What the gateway saw of the approval and the open transactions as it
 * was called.
 *
 * @return array{box_office_level: int, guardian_level: int, approval: string|null}
 */
function approvedGatewayCall(): array
{
    $approval = ApprovalModel::query()->latest('id')->first();

    return [
        'box_office_level' => Tables::db()->transactionLevel(),
        'guardian_level' => $approval?->getConnection()->transactionLevel() ?? -1,
        'approval' => $approval?->status->value,
    ];
}

it('refunds at the gateway outside any transaction, after the approval was consumed', function (): void {
    $payment = Operations::paid($this->payer);
    $this->gateway->refundReturns(function (): OperationResult {
        $this->seen[] = approvedGatewayCall();

        return OperationResult::succeeded('ref_level');
    });

    $asked = Operations::refund($this->payer, $payment, [], 'refund-key')
        ->assertForbidden()
        ->assertJsonPath('code', 'approval_required');

    expect($this->seen->getArrayCopy())->toBe([]);

    Operations::refund($this->payer, $payment, ['approval_id' => $asked->json('approval.id'), 'approval_code' => $this->channel->lastCode()], 'refund-key')
        ->assertCreated();

    expect($this->seen->getArrayCopy())->toBe([
        ['box_office_level' => 0, 'guardian_level' => 0, 'approval' => ApprovalStatus::Consumed->value],
    ]);
});

it('authorises an agent\'s payment at the gateway outside any transaction, after the approval was consumed', function (): void {
    $method = Payments::method($this->payer);
    $this->gateway->authorizeReturns(function (PaymentRequest $request): GatewayResult {
        $this->seen[] = approvedGatewayCall();

        return GatewayResult::authorised('psp_level', $request->merchantReference);
    });
    $arguments = ['payable_type' => 'invoice', 'payable' => ['invoices' => ['INV-1']], 'payment_method' => $method->public_id, 'idempotency_key' => 'pay-1'];

    $asked = mcpToolAs($this->payer, CreatePaymentTool::class, $arguments)->assertStructuredContentPath('code', 'approval_required');

    mcpToolAs($this->payer, CreatePaymentTool::class, [...$arguments, 'approval_id' => mcpContent($asked)['approval']['id'], 'approval_code' => $this->channel->lastCode()])
        ->assertOk();

    expect($this->seen->getArrayCopy())->toBe([
        ['box_office_level' => 0, 'guardian_level' => 0, 'approval' => ApprovalStatus::Consumed->value],
    ]);
});
