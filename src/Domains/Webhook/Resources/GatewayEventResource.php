<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * One event in the webhook inbox: what it is about, the references it
 * names, its amount as `{value, currency}`, and what came of processing
 * it. Never the raw payload; `payload_pruned` says whether it is still
 * kept (so the event can be replayed).
 *
 * @mixin GatewayEventModel
 */
final class GatewayEventResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The event\'s public id (evt_...).')->required(),
            'gateway' => $schema->string()->description('The configured gateway the notification came from.')->required(),
            'merchant_account' => $schema->string()->required(),
            'environment' => $schema->string()->required(),
            'category' => $schema->string()->enum(array_map(static fn (EventCategory $category): string => $category->value, EventCategory::cases()))->required(),
            'type' => $schema->string()->description('The gateway\'s own event name.')->required(),
            'status' => $schema->string()->enum(array_map(static fn (EventStatus $status): string => $status->value, EventStatus::cases()))->required(),
            'error_code' => $schema->string()->nullable()->description('Why the event was ignored, mismatched or failed.')->required(),
            'reference' => $schema->string()->nullable()->required(),
            'original_reference' => $schema->string()->nullable()->required(),
            'merchant_reference' => $schema->string()->nullable()->required(),
            'success' => $schema->boolean()->nullable()->required(),
            'amount' => $schema->object(['value' => $schema->integer()->required(), 'currency' => $schema->string()->required()])->nullable()->required(),
            'attempts' => $schema->integer()->required(),
            'payload_pruned' => $schema->boolean()->description('The raw notification was cleared after the retention period.')->required(),
            'occurred_at' => $schema->string()->nullable()->required(),
            'processed_at' => $schema->string()->nullable()->required(),
            'created_at' => $schema->string()->nullable()->required(),
            'updated_at' => $schema->string()->nullable()->required(),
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
            'gateway' => $event->gateway,
            'merchant_account' => $event->merchant_account,
            'environment' => $event->environment,
            'category' => $event->category->value,
            'type' => $event->type,
            'status' => $event->status->value,
            'error_code' => $event->error_code,
            'reference' => $event->reference,
            'original_reference' => $event->original_reference,
            'merchant_reference' => $event->merchant_reference,
            'success' => $event->success,
            'amount' => $event->money()?->toArray(),
            'attempts' => $event->attempts,
            'payload_pruned' => $event->getRawOriginal('payload') === null,
            'occurred_at' => $event->occurred_at?->toIso8601String(),
            'processed_at' => $event->processed_at?->toIso8601String(),
            'created_at' => $event->created_at?->toIso8601String(),
            'updated_at' => $event->updated_at?->toIso8601String(),
        ];
    }
}
