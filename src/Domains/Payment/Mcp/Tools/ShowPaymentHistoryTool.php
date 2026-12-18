<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests\ShowPaymentHistoryMcpRequest;
use RefactorCircus\BoxOffice\Support\Audit\PaymentHistory;
use RefactorCircus\Keystone\Mcp\Tool;

#[Name('show-payment-history-tool')]
#[Description('Show what was done to one payment, newest first, from the audit log: who did it, through which surface, and which fields changed. Tokens, payloads and addresses are never shown. Cursor paginated.')]
#[IsReadOnly]
final class ShowPaymentHistoryTool extends Tool
{
    public function handle(ShowPaymentHistoryMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payment' => $schema->string()->description('The payment\'s id (pay_...).')->required(),
            'action' => $schema->string()->description('Only entries of this action, such as payment.created.'),
        ] + PaymentHistory::pagination()->schema($schema);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return PaymentHistory::outputSchema($schema);
    }
}
