<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\ShowPaymentHistoryTool;
use RefactorCircus\BoxOffice\Support\Audit\BoxOfficeAudit;
use RefactorCircus\BoxOffice\Tests\Feature\Operations\Operations;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keystone\Testing\FakePermissions;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    $this->payer = user();
});

it('records BoxOffice\'s actions against the payment, named by its public id', function (): void {
    $payment = Operations::paid($this->payer);
    Operations::refund($this->payer, $payment, ['amount' => Operations::amount(250)])->assertCreated();

    $entries = AuditEntryModel::query()->where('source', 'box-office')->get();

    expect($entries)->not->toBeEmpty()
        ->and($entries->pluck('subject_label')->filter()->all())->toContain($payment->public_id);

    mcpToolAs($this->payer, ShowPaymentHistoryTool::class, ['payment' => $payment->public_id])
        ->assertOk()
        ->assertStructuredContentPath('data.0.subject.label', $payment->public_id);
});

it('never writes a token, payload or address to the log', function (): void {
    $method = Payments::method($this->payer, ['token' => 'tok_secret_1']);
    $method->update(['token' => 'tok_secret_2', 'billing_address' => ['line1' => '1 Secret Street']]);

    $log = AuditEntryModel::query()->get()->toJson();

    expect($log)->not->toContain('tok_secret')->not->toContain('Secret Street')
        ->and(BoxOfficeAudit::REDACTED)->toContain('token', 'payload', 'billing_address', 'network_transaction_reference');
});

it('shows a payment\'s history to whoever may see the payment, and the whole of it to auditors', function (): void {
    $payment = Operations::paid($this->payer);
    config()->set('box-office.authorization.enabled', true);
    $stranger = user();
    $auditor = user();
    FakePermissions::install()
        ->grant($this->payer, 'box-office.payments.view')
        ->grant($auditor, 'box-office.audit.view');

    mcpToolAs($this->payer, ShowPaymentHistoryTool::class, ['payment' => $payment->public_id])->assertOk();
    mcpToolAs($stranger, ShowPaymentHistoryTool::class, ['payment' => $payment->public_id])->assertHasErrors(['Unauthorized.']);

    $this->actingAs($stranger)->getJson(route('box-office.history.index'))->assertForbidden();
    $this->actingAs($auditor)->getJson(route('box-office.history.index'))->assertOk();
});
