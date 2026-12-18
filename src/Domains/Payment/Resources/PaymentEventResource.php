<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * One entry of a payment's timeline: a gateway event about it, its
 * category, type, whether it reports success, its amount and how it was
 * processed. Never the raw payload.
 *
 * @mixin GatewayEventModel
 */
final class PaymentEventResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The event\'s public id (evt_...).')->required(),
            'category' => $schema->string()->required(),
            'type' => $schema->string()->required(),
            'success' => $schema->boolean()->nullable()->required(),
            'amount' => $schema->object(['value' => $schema->integer()->required(), 'currency' => $schema->string()->required()])->nullable()->required(),
            'reference' => $schema->string()->nullable()->required(),
            'status' => $schema->string()->required(),
            'error_code' => $schema->string()->nullable()->required(),
            'occurred_at' => $schema->string()->nullable()->required(),
            'processed_at' => $schema->string()->nullable()->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var GatewayEventModel $event */
        $event = $this->resource;

        return [
            'id' => $event->public_id,
            'category' => $event->category->value,
            'type' => $event->type,
            'success' => $event->success,
            'amount' => $event->money()?->toArray(),
            'reference' => $event->reference,
            'status' => $event->status->value,
            'error_code' => $event->error_code,
            'occurred_at' => $event->occurred_at?->toIso8601String(),
            'processed_at' => $event->processed_at?->toIso8601String(),
        ];
    }
}
