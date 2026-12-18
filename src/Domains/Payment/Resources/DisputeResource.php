<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * A dispute on a payment as the gateway reported it: its public id, the
 * payment's, the gateway's reference, the amount as `{value, currency}`,
 * the reason, its status, the evidence deadline, and when it opened and
 * closed.
 *
 * @mixin DisputeModel
 */
final class DisputeResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The dispute\'s public id (dp_...).')->required(),
            'payment_id' => $schema->string()->description('The payment\'s public id.')->required(),
            'reference' => $schema->string()->description('The gateway\'s reference for the dispute.')->required(),
            'amount' => $schema->object(['value' => $schema->integer()->required(), 'currency' => $schema->string()->required()])->required(),
            'reason' => $schema->string()->nullable()->required(),
            'status' => $schema->string()->enum(array_map(static fn (DisputeStatus $status): string => $status->value, DisputeStatus::cases()))->required(),
            'evidence_due_by' => $schema->string()->nullable()->required(),
            'opened_at' => $schema->string()->nullable()->required(),
            'closed_at' => $schema->string()->nullable()->required(),
            'created_at' => $schema->string()->nullable()->required(),
            'updated_at' => $schema->string()->nullable()->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var DisputeModel $dispute */
        $dispute = $this->resource;

        return [
            'id' => $dispute->public_id,
            'payment_id' => $dispute->payment->public_id,
            'reference' => $dispute->gateway_reference,
            'amount' => $dispute->money()->toArray(),
            'reason' => $dispute->reason,
            'status' => $dispute->status->value,
            'evidence_due_by' => $dispute->evidence_due_by?->toIso8601String(),
            'opened_at' => $dispute->opened_at?->toIso8601String(),
            'closed_at' => $dispute->closed_at?->toIso8601String(),
            'created_at' => $dispute->created_at?->toIso8601String(),
            'updated_at' => $dispute->updated_at?->toIso8601String(),
        ];
    }
}
