<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RefundsPayments;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests\CreateRefundMcpRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\RefundResource;
use RefactorCircus\BoxOffice\Mcp\Concerns\WriteTool;
use RefactorCircus\Keystone\Mcp\Tool;

#[Name('create-refund-tool')]
#[Description('Refund a payment\'s captured funds: all that is refundable, or an amount. Needs the account holder\'s approval: the first call answers approval_required; call again with the same arguments plus approval_id and approval_code. Answers the refund, pending until the gateway confirms it on some gateways.')]
final class CreateRefundTool extends Tool
{
    use WriteTool;

    public function handle(CreateRefundMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payment' => $schema->string()->description('The payment\'s id (pay_...).')->required(),
            'amount' => $schema->object([
                'value' => $schema->integer()->min(1)->description('In the currency\'s minor units (cents for USD).')->required(),
                'currency' => $schema->string()->description('ISO 4217 code; must be the payment\'s.')->required(),
            ])->description('How much to refund; all that remains when left out.'),
            'reason' => $schema->string()->enum(['duplicate', 'fraudulent', 'requested_by_customer', 'other'])->description('Why it is refunded.'),
            'metadata' => $schema->object()->description('Up to 20 strings kept with the refund (never sent to the gateway).'),
        ] + $this->writeSchema($schema);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return RefundResource::structuredSchema($schema);
    }

    public function shouldRegister(): bool
    {
        return $this->writable(RefundsPayments::class);
    }
}
