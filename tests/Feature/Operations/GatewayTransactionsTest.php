<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\OperationResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\PaymentRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeGateway;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\BoxOffice\Tests\Feature\Operations\Operations;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;

/*
 * AC 28 (B-10): with the approval gate off, BoxOffice never holds one of
 * its own transactions open while it calls the gateway. With it on, see
 * tests/Approvals/GatewayTransactionsTest.php.
 */

beforeEach(function (): void {
    config()->set('box-office.guardian.enabled', false);
    $this->gateway = Payments::setUp();
    $this->payer = user();
    $this->levels = new ArrayObject;
});

/**
 * Record BoxOffice's connection's transaction level as the gateway is
 * called for the operation.
 */
function recordTransactionLevel(string $operation): void
{
    /** @var ArrayObject<string, list<int>> $levels */
    $levels = test()->levels;
    $levels[$operation] = [...($levels[$operation] ?? []), Tables::db()->transactionLevel()];
}

it('creates a payment at the gateway outside any transaction', function (): void {
    $this->gateway
        ->createCustomerReturns(function (string $customerReference): string {
            recordTransactionLevel(FakeGateway::CREATE_CUSTOMER);

            return 'fake_cus_'.$customerReference;
        })
        ->authorizeReturns(function (PaymentRequest $request): GatewayResult {
            recordTransactionLevel(FakeGateway::AUTHORIZE);

            return GatewayResult::authorised('psp_level', $request->merchantReference);
        });

    Operations::paid($this->payer);

    expect($this->levels->getArrayCopy())->toBe([FakeGateway::CREATE_CUSTOMER => [0], FakeGateway::AUTHORIZE => [0]]);
});

it('captures, voids and refunds at the gateway outside any transaction', function (): void {
    $this->gateway
        ->captureReturns(function (): OperationResult {
            recordTransactionLevel(FakeGateway::CAPTURE);

            return OperationResult::succeeded('cap_level');
        })
        ->cancelReturns(function (): OperationResult {
            recordTransactionLevel(FakeGateway::CANCEL);

            return OperationResult::succeeded('can_level');
        })
        ->refundReturns(function (): OperationResult {
            recordTransactionLevel(FakeGateway::REFUND);

            return OperationResult::succeeded('ref_level');
        });

    Operations::capture($this->payer, Operations::authorised($this->payer))->assertCreated();
    Operations::cancel($this->payer, Operations::authorised($this->payer, ['INV-2']))->assertOk();
    Operations::refund($this->payer, Operations::paid($this->payer, ['INV-3']), ['amount' => Operations::amount(50)])->assertCreated();

    $this->gateway->assertCaptured();
    $this->gateway->assertCancelled();
    $this->gateway->assertRefunded();

    expect($this->levels->getArrayCopy())->toBe([
        FakeGateway::CAPTURE => [0],
        FakeGateway::CANCEL => [0],
        FakeGateway::REFUND => [0],
    ]);
});

it('disables a removed method\'s token at the gateway outside any transaction', function (): void {
    $method = Payments::method($this->payer);
    $this->gateway->disableTokenReturns(function (): null {
        recordTransactionLevel(FakeGateway::DISABLE_TOKEN);

        return null;
    });

    $this->actingAs($this->payer)
        ->deleteJson(route('box-office.methods.destroy', $method->public_id), [], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertNoContent();

    expect($this->levels->getArrayCopy())->toBe([FakeGateway::DISABLE_TOKEN => [0]]);
});
