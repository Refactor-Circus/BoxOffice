<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CapturesPayments;
use RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests\CapturePaymentMcpRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\CaptureResource;
use RefactorCircus\BoxOffice\Mcp\Concerns\WriteTool;
use RefactorCircus\Keystone\Mcp\Tool;

#[Name('capture-payment-tool')]
#[Description('Capture an authorised payment (status requires_capture): all that is capturable, or an amount. final releases the rest. Needs the account holder\'s approval: the first call answers approval_required; call again with the same arguments plus approval_id and approval_code. Answers the capture, pending until the gateway confirms it on some gateways.')]
final class CapturePaymentTool extends Tool
{
    use WriteTool;

    public function handle(CapturePaymentMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payment' => $schema->string()->description('The payment\'s id (pay_...).')->required(),
            'amount' => $schema->object([
                'value' => $schema->integer()->min(1)->description('In the currency\'s minor units (cents for USD).')->required(),
                'currency' => $schema->string()->description('ISO 4217 code; must be the payment\'s.')->required(),
            ])->description('How much to capture; all that remains when left out.'),
            'final' => $schema->boolean()->description('The last capture: release what is left of the authorisation.'),
        ] + $this->writeSchema($schema);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return CaptureResource::structuredSchema($schema);
    }

    public function shouldRegister(): bool
    {
        return $this->writable(CapturesPayments::class);
    }
}
