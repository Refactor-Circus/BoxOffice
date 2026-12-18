<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ListPaymentsData;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests\ListPaymentsMcpRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Name('list-payments-tool')]
#[Description('List payments, newest first: your own, or everyone\'s for staff who may see every payment. Filter by status or payable type. Amounts are {value, currency} with value in the currency\'s minor units.')]
#[IsReadOnly]
final class ListPaymentsTool extends Tool
{
    public function handle(ListPaymentsMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(array_map(static fn (PaymentStatus $status): string => $status->value, PaymentStatus::cases()))->description('Only payments in this status.'),
            'payable_type' => $schema->string()->description('Only payments for this payable type.'),
        ] + ListPaymentsData::pagination()->schema($schema);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return PaymentResource::collectionSchema($schema, ListPaymentsData::pagination());
    }
}
