<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Mcp;

use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\BoxOffice\BoxOfficeServiceProvider;
use RefactorCircus\BoxOffice\Domains\Method\Mcp\Tools\DeletePaymentMethodTool;
use RefactorCircus\BoxOffice\Domains\Method\Mcp\Tools\ListPaymentMethodsTool;
use RefactorCircus\BoxOffice\Domains\Payable\Mcp\Tools\ListPayablesTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\CancelPaymentTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\CapturePaymentTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\CreatePaymentTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\CreateRefundTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\ListDisputesTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\ListPaymentsTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\ListRefundsTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\ShowPaymentHistoryTool;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools\ShowPaymentTool;
use RefactorCircus\BoxOffice\Domains\Webhook\Mcp\Tools\ListGatewayEventsTool;
use RefactorCircus\BoxOffice\Support\Audit\BoxOfficeAudit;
use RefactorCircus\Keystone\Mcp\Server;

#[Name('BoxOffice')]
#[Version('0.1.0')]
#[Instructions(
    'Payments for anything the application registers as payable (invoices, orders, ...), in any currency. '.
    'Amounts are {value, currency}: value is an integer in the currency\'s minor units (1250 USD is $12.50; JPY has none, KWD three). '.
    'Find what can be paid with list-payables-tool and the saved methods with list-payment-methods-tool; agents never enter card details, '.
    'so create-payment-tool charges saved methods only. Every write (create-payment-tool, capture-payment-tool, cancel-payment-tool, '.
    'create-refund-tool, delete-payment-method-tool) takes an idempotency_key: retry with the same key and arguments and it runs once. '.
    'Writes need the account holder\'s approval: the first call answers approval_required with what is being approved and where the code went; '.
    'show that to the person, ask them for the code, and call the same tool again with the same arguments plus approval_id and approval_code. '.
    'Never guess or reuse a code. Errors are RFC 9457 problem documents: read type and detail before retrying.',
)]
final class BoxOfficeServer extends Server
{
    /**
     * Every tool the server declares: reads, then the approval-gated
     * writes, which register only while `box-office.mcp.writes.enabled` is
     * on and the default gateway can do them. Keen adds
     * `list-box-office-history-tool` while BoxOffice audits, and Cortex,
     * when installed, offers them all to its agents.
     *
     * @var array<int, class-string<Tool>>
     */
    public const array TOOLS = [
        // Reads
        ListPaymentsTool::class,
        ShowPaymentTool::class,
        ListPaymentMethodsTool::class,
        ListPayablesTool::class,
        ListRefundsTool::class,
        ListDisputesTool::class,
        ListGatewayEventsTool::class,
        ShowPaymentHistoryTool::class,

        // Writes
        CreatePaymentTool::class,
        CapturePaymentTool::class,
        CancelPaymentTool::class,
        CreateRefundTool::class,
        DeletePaymentMethodTool::class,
    ];

    /**
     * @var array<int, Tool|class-string<Tool>>
     */
    protected array $tools = self::TOOLS;

    /**
     * The declared tools plus Keen's history tool, decided again for every
     * context (assigned from `TOOLS`, so it is added once however often the
     * context is built).
     */
    public function createContext(): ServerContext
    {
        $this->tools = [...self::TOOLS, ...BoxOfficeAudit::historyTools(BoxOfficeServiceProvider::KEY)];

        return parent::createContext();
    }
}
