<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Mcp\Server\Testing\TestResponse;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\BoxOffice\Mcp\BoxOfficeServer;
use RefactorCircus\BoxOffice\Tests\Approvals\ApprovalsTestCase;
use RefactorCircus\BoxOffice\Tests\PennantTestCase;
use RefactorCircus\BoxOffice\Tests\TestCase;
use RefactorCircus\Keystone\Testing\McpTools;
use RefactorCircus\Keystone\Testing\Parity;
use Workbench\App\Models\User;
use Workbench\Database\Factories\UserFactory;

// Unit tests stay framework-free (testing/test-layers); Feature tests boot
// the package.
uses(TestCase::class)->in('Feature');
uses(PennantTestCase::class)->in('Pennant');

// The approval tests boot Guardian beside BoxOffice, with the gate on.
uses(ApprovalsTestCase::class)->in('Approvals');

/**
 * A new workbench user, the default payer.
 */
function user(): User
{
    return UserFactory::new()->create();
}

/**
 * Call a BoxOffice tool as an MCP client does, checking its answer against
 * the tool's output schema.
 *
 * @param  class-string<Tool>  $tool
 * @param  array<string, mixed>  $arguments
 */
function mcpTool(string $tool, array $arguments = []): TestResponse
{
    return McpTools::call(BoxOfficeServer::class, $tool, $arguments);
}

/**
 * Call a BoxOffice tool as the given user, as `mcpTool()` does.
 *
 * @param  class-string<Tool>  $tool
 * @param  array<string, mixed>  $arguments
 */
function mcpToolAs(Authenticatable $user, string $tool, array $arguments = []): TestResponse
{
    test()->actingAs($user);

    return mcpTool($tool, $arguments);
}

/**
 * Actions deliberately left off a surface, keyed by action, with the
 * surfaces they are missing from.
 *
 * @var array<string, list<string>>
 */
const PARITY_EXCEPTIONS = [
    // Internal steps of other actions, the scheduler or webhook processing:
    // no caller asks for them directly.
    'CompleteIdempotencyKeyAction' => ['http', 'mcp'],
    'PruneIdempotencyKeysAction' => ['http', 'mcp'],
    'ReleaseIdempotencyKeyAction' => ['http', 'mcp'],
    'ReserveIdempotencyKeyAction' => ['http', 'mcp'],
    'ApplyTokenEventAction' => ['http', 'mcp'],
    'RecordConsentAction' => ['http', 'mcp'],
    'RecordMethodSetupResultAction' => ['http', 'mcp'],
    'SaveMethodAction' => ['http', 'mcp'],
    'EnsureCustomerAction' => ['http', 'mcp'],
    'ExpirePaymentSessionsAction' => ['http', 'mcp'],
    'RecordCaptureResultAction' => ['http', 'mcp'],
    'RecordDisputeAction' => ['http', 'mcp'],
    'RecordPaymentResultAction' => ['http', 'mcp'],
    'RecordRefundResultAction' => ['http', 'mcp'],
    'ResolveUnknownPaymentsAction' => ['http', 'mcp'],
    'ProcessGatewayEventAction' => ['http', 'mcp'],
    'PruneGatewayEventsAction' => ['http', 'mcp'],
    'ReconcileUnmatchedTokenEventsAction' => ['http', 'mcp'],
    // Follow-up delivery, status checks and the sweeps run on the queue
    // and the schedule.
    'DeliverFollowUpAction' => ['http', 'mcp'],
    'RecordFollowUpOutcomeAction' => ['http', 'mcp'],
    'CheckFollowUpStatusAction' => ['http', 'mcp'],
    'ExpireFollowUpLeasesAction' => ['http', 'mcp'],
    'ReportPaymentIssuesAction' => ['http', 'mcp'],
    // Operator-only (D-15): recoveries, claim release and key rotation are
    // console commands, never an API or an agent's tool.
    'RecoverPaymentAction' => ['http', 'mcp'],
    'RecoverFollowUpAction' => ['http', 'mcp'],
    'RecoverOperationAction' => ['http', 'mcp'],
    'ReleaseClaimsAction' => ['http', 'mcp'],
    'RotateEncryptionAction' => ['http', 'mcp'],
    // Gateways post webhooks; agents do not.
    'RecordGatewayEventsAction' => ['mcp'],
    // Card entry, 3DS returns and hosted checkout need the payer's browser
    // and the gateway's hosted fields: agents never handle card entry
    // (AC 61), so they charge saved methods only.
    'SetupMethodAction' => ['mcp'],
    'ConfirmMethodSetupAction' => ['mcp'],
    'ShowMethodSetupAction' => ['mcp'],
    'ConfirmPaymentAction' => ['mcp'],
    'CreatePaymentSessionAction' => ['mcp'],
    // The v0.1 tool set (D-14): a payment's gateway timeline and webhook
    // replay stay on the JSON API; show-payment-history-tool covers what
    // was done to a payment.
    'ListPaymentEventsAction' => ['mcp'],
    'ReplayGatewayEventAction' => ['mcp'],
    // Operator reads for the Atrium module: recovery stays an operator tool
    // (v0.1 Q-4), and follow-ups are its input.
    'ListFollowUpsAction' => ['mcp'],
    'ListRecoveriesAction' => ['mcp'],
];

/**
 * Actions missing from a surface, keyed by surface, less the exceptions.
 *
 * @return array<string, list<string>>
 */
function parityGaps(): array
{
    $root = dirname(__DIR__).'/src';

    return Parity::gaps($root.'/Domains/*/Actions/*.php', [
        'http' => $root.'/Domains/*/Http/Requests/*.php',
        'mcp' => $root.'/Domains/*/Mcp/Requests/*.php',
    ], PARITY_EXCEPTIONS);
}

/**
 * A tool call's structured content (an error's problem document too).
 *
 * @return array<string, mixed>
 */
function mcpContent(TestResponse $response): array
{
    /** @var array{result?: array{structuredContent?: array<string, mixed>}} $payload */
    $payload = (fn (): array => $this->response->toArray())->call($response);

    return $payload['result']['structuredContent'] ?? [];
}
