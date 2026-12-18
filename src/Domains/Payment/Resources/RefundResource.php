<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\RefundStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * One refund of a payment: its public id, the payment's, who made it
 * (`package` or `external`), the amount as `{value, currency}`, the
 * reason, its status, the gateway's reference, why it failed and its
 * metadata.
 *
 * @mixin RefundModel
 */
final class RefundResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The refund\'s public id (re_...).')->required(),
            'payment_id' => $schema->string()->description('The payment\'s public id.')->required(),
            'origin' => $schema->string()->enum(['package', 'external'])->required(),
            'amount' => $schema->object(['value' => $schema->integer()->required(), 'currency' => $schema->string()->required()])->required(),
            'reason' => $schema->string()->nullable()->required(),
            'status' => $schema->string()->enum(array_map(static fn (RefundStatus $status): string => $status->value, RefundStatus::cases()))->required(),
            'reference' => $schema->string()->nullable()->description('The gateway\'s reference for the refund.')->required(),
            'failure_code' => $schema->string()->nullable()->required(),
            'metadata' => $schema->object()->nullable()->required(),
            'created_at' => $schema->string()->nullable()->required(),
            'updated_at' => $schema->string()->nullable()->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var RefundModel $refund */
        $refund = $this->resource;

        return [
            'id' => $refund->public_id,
            'payment_id' => $refund->payment->public_id,
            'origin' => $refund->origin->value,
            'amount' => $refund->money()->toArray(),
            'reason' => $refund->reason,
            'status' => $refund->status->value,
            'reference' => $refund->reference,
            'failure_code' => $refund->failure_code,
            'metadata' => $refund->metadata,
            'created_at' => $refund->created_at?->toIso8601String(),
            'updated_at' => $refund->updated_at?->toIso8601String(),
        ];
    }
}
