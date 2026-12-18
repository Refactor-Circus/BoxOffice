<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CancelsPayments;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests\CancelPaymentMcpRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentResource;
use RefactorCircus\BoxOffice\Mcp\Concerns\WriteTool;
use RefactorCircus\Keystone\Mcp\Tool;

#[Name('cancel-payment-tool')]
#[Description('Void a payment before capture, with a reason. Needs the account holder\'s approval: the first call answers approval_required; call again with the same arguments plus approval_id and approval_code. Answers the payment: canceled, or unchanged while the gateway has yet to confirm.')]
final class CancelPaymentTool extends Tool
{
    use WriteTool;

    public function handle(CancelPaymentMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payment' => $schema->string()->description('The payment\'s id (pay_...).')->required(),
            'reason' => $schema->string()->description('Why it is voided, kept with the payment.'),
        ] + $this->writeSchema($schema);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return PaymentResource::structuredSchema($schema);
    }

    public function shouldRegister(): bool
    {
        return $this->writable(CancelsPayments::class);
    }
}
