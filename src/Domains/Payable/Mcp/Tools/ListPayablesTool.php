<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payable\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\BoxOffice\Domains\Payable\Mcp\Requests\ListPayablesMcpRequest;
use RefactorCircus\BoxOffice\Domains\Payable\Resources\PayableResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Name('list-payables-tool')]
#[Description('List what you may pay of a payable type the application registered (invoices, orders, ...), with each one\'s amount due. Pass a payable\'s key in create-payment-tool\'s payable selection.')]
#[IsReadOnly]
final class ListPayablesTool extends Tool
{
    public function handle(ListPayablesMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payable_type' => $schema->string()->description('A payable type from box-office.payables, such as invoice.')->required(),
            'status' => $schema->string()->description('The payable type\'s own status filter, such as open.'),
            'page' => $schema->integer()->min(1)->description('The page to show.'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return PayableResource::collectionSchema($schema);
    }
}
