<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests\CreatePaymentMcpRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentResource;
use RefactorCircus\BoxOffice\Mcp\Concerns\WriteTool;
use RefactorCircus\Keystone\Mcp\Tool;

#[Name('create-payment-tool')]
#[Description('Pay a payable with one of your saved payment methods (pm_..., from list-payment-methods-tool). Agents never enter card details: only saved methods are charged. Needs the account holder\'s approval: the first call answers approval_required with what is being approved; call again with the same arguments plus approval_id and approval_code. A declined payment answers payment_declined with the payment.')]
final class CreatePaymentTool extends Tool
{
    use WriteTool;

    public function handle(CreatePaymentMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payable_type' => $schema->string()->description('A payable type from box-office.payables, such as invoice (see list-payables-tool).')->required(),
            'payable' => $schema->object()->description('The payable type\'s selection, such as {"invoices": ["INV-1"]}.')->required(),
            'payment_method' => $schema->string()->description('The saved method\'s id (pm_...).')->required(),
            'capture_method' => $schema->string()->enum(['automatic', 'manual'])->description('manual holds the funds for capture-payment-tool; the payable may force one.'),
        ] + $this->writeSchema($schema);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return PaymentResource::structuredSchema($schema);
    }

    public function shouldRegister(): bool
    {
        return $this->writable();
    }
}
