<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\Registrar;
use RefactorCircus\BoxOffice\BoxOfficeServiceProvider;
use RefactorCircus\BoxOffice\Domains\Method\Mcp\Tools\ListPaymentMethodsTool;
use RefactorCircus\BoxOffice\Domains\Payable\Mcp\Tools\ListPayablesTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\ListDisputesTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\ListPaymentsTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\ListRefundsTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\ShowPaymentHistoryTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\ShowPaymentTool;
use RefactorCircus\BoxOffice\Domains\Webhook\Mcp\Tools\ListGatewayEventsTool;
use RefactorCircus\BoxOffice\Mcp\BoxOfficeServer;
use RefactorCircus\BoxOffice\Tests\Feature\Operations\Operations;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use RefactorCircus\Keystone\Testing\FakePermissions;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    $this->payer = user();
});

it('declares every BoxOffice tool, read-only ones marked so', function (): void {
    $names = array_map(static fn (string $tool): string => app($tool)->name(), BoxOfficeServer::TOOLS);

    expect($names)->toBe([
        'list-payments-tool',
        'show-payment-tool',
        'list-payment-methods-tool',
        'list-payables-tool',
        'list-refunds-tool',
        'list-disputes-tool',
        'list-gateway-events-tool',
        'show-payment-history-tool',
        'create-payment-tool',
        'capture-payment-tool',
        'cancel-payment-tool',
        'create-refund-tool',
        'delete-payment-method-tool',
    ])->and(app(ShowPaymentTool::class)->toArray()['annotations'] ?? [])->toMatchArray(['readOnlyHint' => true]);
});

it('serves the MCP server at mcp/box-office behind the API\'s authentication', function (): void {
    $route = collect(Route::getRoutes()->getRoutes())->first(static fn (Illuminate\Routing\Route $route): bool => $route->uri() === 'mcp/box-office' && in_array('POST', $route->methods(), true));

    expect($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->toContain('auth:api');
});

it('marks every read tool read-only', function (string $tool): void {
    expect(app($tool)->toArray()['annotations'] ?? [])->toMatchArray(['readOnlyHint' => true]);
})->with([
    ListPaymentsTool::class,
    ShowPaymentTool::class,
    ListPaymentMethodsTool::class,
    ListPayablesTool::class,
    ListRefundsTool::class,
    ListDisputesTool::class,
    ListGatewayEventsTool::class,
    ShowPaymentHistoryTool::class,
]);

it('serves the MCP server over stdio as box-office only while local is on', function (bool $local): void {
    config()->set('box-office.mcp.local.enabled', $local);
    Mcp::swap($mcp = new Registrar);

    (fn () => $this->registerMcpServer())->call(new BoxOfficeServiceProvider(app()));

    expect($mcp->getLocalServer('box-office') !== null)->toBe($local)
        ->and($mcp->getWebServer('mcp/box-office'))->not->toBeNull();
})->with(['local on' => true, 'local off' => false]);

it('lists the caller\'s own payments and shows one, never another payer\'s to them', function (): void {
    $payment = Operations::paid($this->payer);
    Operations::paid(user(), ['INV-2']);

    mcpToolAs($this->payer, ListPaymentsTool::class)
        ->assertOk()
        ->assertStructuredContentCount(1, 'data')
        ->assertStructuredContentPath('data.0.id', $payment->public_id)
        ->assertStructuredContentPath('data.0.amount', ['value' => 1250, 'currency' => 'USD']);

    mcpToolAs($this->payer, ShowPaymentTool::class, ['payment' => $payment->public_id])
        ->assertOk()
        ->assertStructuredContentPath('data.status', 'succeeded');

    mcpToolAs($this->payer, ShowPaymentTool::class, ['payment' => 'pay_missing'])->assertHasErrors(['Not found.']);
});

it('refuses a payment to a caller the payment policy refuses', function (): void {
    $payment = Operations::paid($this->payer);
    config()->set('box-office.authorization.enabled', true);
    $stranger = user();
    FakePermissions::install()->grant($stranger, 'box-office.payments.view');

    mcpToolAs($stranger, ShowPaymentTool::class, ['payment' => $payment->public_id])->assertHasErrors(['Unauthorized.']);
    mcpToolAs($stranger, ListRefundsTool::class, ['payment' => $payment->public_id])->assertHasErrors(['Unauthorized.']);
});

it('lists the caller\'s stored methods without their tokens, and what they may pay', function (): void {
    $method = Payments::method($this->payer);

    $methods = mcpToolAs($this->payer, ListPaymentMethodsTool::class)
        ->assertOk()
        ->assertStructuredContentPath('data.0.id', $method->public_id);

    expect(json_encode(mcpContent($methods)))->not->toContain((string) $method->token);

    mcpToolAs($this->payer, ListPayablesTool::class, ['payable_type' => 'invoice'])
        ->assertOk()
        ->assertSee('INV-1');

    mcpToolAs($this->payer, ListPayablesTool::class, ['payable_type' => 'unknown'])->assertHasErrors();
});

it('lists a payment\'s refunds, disputes and the webhook inbox', function (): void {
    $payment = Operations::paid($this->payer);
    Operations::refund($this->payer, $payment, ['amount' => Operations::amount(250)])->assertCreated();

    mcpToolAs($this->payer, ListRefundsTool::class, ['payment' => $payment->public_id])
        ->assertOk()
        ->assertStructuredContentPath('data.0.amount', ['value' => 250, 'currency' => 'USD']);

    mcpToolAs($this->payer, ListDisputesTool::class)->assertOk()->assertStructuredContentCount(0, 'data');
    mcpToolAs($this->payer, ListGatewayEventsTool::class)->assertOk()->assertStructuredContentCount(0, 'data');
});

it('reaches every action from the JSON API and from MCP, but for the exceptions named', function (): void {
    expect(parityGaps())->toBe([]);
});
