<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\BoxOffice\Domains\Webhook\Data\ListGatewayEventsData;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Mcp\Requests\ListGatewayEventsMcpRequest;
use RefactorCircus\BoxOffice\Domains\Webhook\Resources\GatewayEventResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Name('list-gateway-events-tool')]
#[Description('List the webhook notifications gateways sent, newest first, with how each was processed (processed, ignored, mismatch, unmatched, failed, ...). Operators only. Filter by status, category or gateway.')]
#[IsReadOnly]
final class ListGatewayEventsTool extends Tool
{
    public function handle(ListGatewayEventsMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(array_map(static fn (EventStatus $status): string => $status->value, EventStatus::cases()))->description('Only events in this status.'),
            'category' => $schema->string()->enum(array_map(static fn (EventCategory $category): string => $category->value, EventCategory::cases()))->description('Only events of this category.'),
            'gateway' => $schema->string()->description('Only events from this configured gateway name.'),
        ] + ListGatewayEventsData::pagination()->schema($schema);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return GatewayEventResource::collectionSchema($schema, ListGatewayEventsData::pagination());
    }
}
