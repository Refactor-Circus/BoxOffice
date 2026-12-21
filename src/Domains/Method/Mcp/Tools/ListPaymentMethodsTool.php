<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\BoxOffice\Domains\Method\Data\ListMethodsData;
use RefactorCircus\BoxOffice\Domains\Method\Mcp\Requests\ListPaymentMethodsMcpRequest;
use RefactorCircus\BoxOffice\Domains\Method\Resources\MethodResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Name('list-payment-methods-tool')]
#[Description('List saved payment methods (cards and bank accounts): brand, last four, expiry and whether a token event disabled one. Your own, or another payer\'s for staff who may manage any method. Use a method\'s id (pm_...) with create-payment-tool.')]
#[IsReadOnly]
final class ListPaymentMethodsTool extends Tool
{
    public function handle(ListPaymentMethodsMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->description('Only methods of this type: card, bank_account, or a gateway\'s own type.'),
            'payer_type' => $schema->string()->description('Another payer\'s type alias from box-office.payers, with payer_id. Staff only.'),
            'payer_id' => $schema->string()->description('Another payer\'s id, with payer_type. Staff only.'),
        ] + ListMethodsData::pagination()->schema($schema);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return MethodResource::collectionSchema($schema, ListMethodsData::pagination());
    }
}
