<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\ShowPaymentHistoryTool;
use RefactorCircus\BoxOffice\Facades\BoxOffice;
use RefactorCircus\BoxOffice\Mcp\BoxOfficeServer;
use RefactorCircus\BoxOffice\Support\Audit\BoxOfficeAudit;
use RefactorCircus\BoxOffice\Tests\Feature\Operations\Operations;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use RefactorCircus\Keen\Audit\AuditHooks;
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

it('serves Keen\'s history route inside BoxOffice\'s own group only while box-office.keen.history.routes is strictly true', function (mixed $flag, bool $served): void {
    expect(Route::has('box-office.history.index'))->toBeTrue()
        ->and(route('box-office.history.index', absolute: false))->toBe('/box-office/history');

    config()->set('box-office.keen.history.routes', $flag);
    BoxOffice::routes('billing', ['api', 'auth:api'], 'box-office.billing.');
    app('router')->getRoutes()->refreshNameLookups();

    expect(Route::has('box-office.billing.history.index'))->toBe($served)
        ->and(Route::has('box-office.billing.payments.index'))->toBeTrue();
})->with([
    'true' => [true, true],
    'false' => [false, false],
    'the string "true"' => ['true', false],
]);

it('refuses the history to a guest', function (): void {
    $this->getJson(route('box-office.history.index'))->assertUnauthorized();
});

it('offers list-box-office-history-tool only while box-office.keen.history.mcp is strictly true and BoxOffice audits, once however often the context is built', function (): void {
    $server = new BoxOfficeServer(new FakeTransporter);
    $names = fn (): array => array_values($server->createContext()->tools()->map(static fn (Tool $tool): string => $tool->name())->all());

    expect($names())->toContain('list-box-office-history-tool')
        ->and(array_count_values($names())['list-box-office-history-tool'])->toBe(1);

    config()->set('box-office.keen.history.mcp', 'true');
    expect($names())->not->toContain('list-box-office-history-tool');

    config()->set('box-office.keen.history.mcp', true);
    config()->set('box-office.audit.enabled', false);
    expect($names())->not->toContain('list-box-office-history-tool')
        ->toContain('show-payment-history-tool');
});

it('ships both history flags on, coerced to booleans', function (): void {
    expect(config('box-office.keen.history.routes'))->toBeTrue()
        ->and(config('box-office.keen.history.mcp'))->toBeTrue();
});

it('redacts the secret fields for every BoxOffice model, and lists every model', function (): void {
    $models = array_map(
        static fn (string $file): string => 'RefactorCircus\\BoxOffice\\Domains\\'.str_replace(['/', '.php'], ['\\', ''], str($file)->after('/src/Domains/')->toString()),
        glob(dirname(__DIR__, 2).'/src/Domains/*/Models/*.php') ?: [],
    );

    expect(BoxOfficeAudit::MODELS)->toEqualCanonicalizing($models);

    $redacted = new ReflectionProperty(AuditHooks::class, 'redactedFor');
    $byModel = $redacted->getValue(app(AuditHooks::class));

    foreach (BoxOfficeAudit::MODELS as $class) {
        expect($byModel[$class] ?? [])->toEqualCanonicalizing(BoxOfficeAudit::REDACTED);
    }
});
