<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests\ShowPaymentMcpRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Name('show-payment-tool')]
#[Description('Show one payment by its id (pay_...): status, amounts captured, refunded and disputed, lines, method (brand and last four only), captures, refunds and disputes.')]
#[IsReadOnly]
final class ShowPaymentTool extends Tool
{
    public function handle(ShowPaymentMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payment' => $schema->string()->description('The payment\'s id (pay_...).')->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return PaymentResource::structuredSchema($schema);
    }
}
