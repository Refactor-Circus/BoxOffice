<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ListRefundsData;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests\ListRefundsMcpRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\RefundResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Name('list-refunds-tool')]
#[Description('List a payment\'s refunds, newest first, with their status (pending until the gateway confirms, succeeded, failed, canceled or unknown).')]
#[IsReadOnly]
final class ListRefundsTool extends Tool
{
    public function handle(ListRefundsMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payment' => $schema->string()->description('The payment\'s id (pay_...).')->required(),
        ] + ListRefundsData::pagination()->schema($schema);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return RefundResource::collectionSchema($schema, ListRefundsData::pagination());
    }
}
