<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use RefactorCircus\BoxOffice\Domains\Method\Mcp\Requests\DeletePaymentMethodMcpRequest;
use RefactorCircus\BoxOffice\Domains\Method\Resources\MethodResource;
use RefactorCircus\BoxOffice\Mcp\Concerns\WriteTool;
use RefactorCircus\Keystone\Mcp\Tool;

#[Name('delete-payment-method-tool')]
#[Description('Remove a saved payment method and disable its token at the gateway, so it can never be charged again. Needs the account holder\'s approval: the first call answers approval_required; call again with the same arguments plus approval_id and approval_code.')]
final class DeletePaymentMethodTool extends Tool
{
    use WriteTool;

    public function handle(DeletePaymentMethodMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'method' => $schema->string()->description('The saved method\'s id (pm_...).')->required(),
        ] + $this->writeSchema($schema);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return MethodResource::structuredSchema($schema);
    }

    public function shouldRegister(): bool
    {
        return $this->writable();
    }
}
