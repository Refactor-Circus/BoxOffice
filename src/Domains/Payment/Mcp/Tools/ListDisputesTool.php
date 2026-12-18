<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ListDisputesData;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests\ListDisputesMcpRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\DisputeResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Name('list-disputes-tool')]
#[Description('List disputes (chargebacks), newest first, with the amount disputed and the evidence due date. Staff only. Evidence is submitted in the gateway, not here.')]
#[IsReadOnly]
final class ListDisputesTool extends Tool
{
    public function handle(ListDisputesMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(array_map(static fn (DisputeStatus $status): string => $status->value, DisputeStatus::cases()))->description('Only disputes in this status.'),
            'currency' => $schema->string()->description('Only disputes in this ISO 4217 currency (USD).'),
        ] + ListDisputesData::pagination()->schema($schema);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return DisputeResource::collectionSchema($schema, ListDisputesData::pagination());
    }
}
