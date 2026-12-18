<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\Reconciliation;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * One follow-up of a secured payment: the payment's public id, its name
 * and delivery state, the attempts and lease, the remote receipt, and what
 * the last remote status check found. Never the attempt id.
 *
 * @mixin FollowUpModel
 */
final class FollowUpResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'payment' => $schema->string()->description('The payment\'s public id.')->required(),
            'name' => $schema->string()->description('The follow-up handler\'s name.')->required(),
            'state' => $schema->string()->enum(array_map(static fn (FollowUpState $state): string => $state->value, FollowUpState::cases()))->required(),
            'attempts' => $schema->integer()->required(),
            'attempted_at' => $schema->string()->nullable()->required(),
            'lease_expires_at' => $schema->string()->nullable()->description('When the current delivery\'s lease runs out.')->required(),
            'error_code' => $schema->string()->nullable()->description('Why the last delivery failed or its outcome is unknown.')->required(),
            'receipt' => $schema->string()->nullable()->description('The remote system\'s receipt for the delivery.')->required(),
            'received_at' => $schema->string()->nullable()->required(),
            'reconciliation' => $schema->string()->enum(array_map(static fn (Reconciliation $reconciliation): string => $reconciliation->value, Reconciliation::cases()))->nullable()->description('What the last remote status check found.')->required(),
            'remote_delivery_state' => $schema->string()->nullable()->required(),
            'remote_processor_state' => $schema->string()->nullable()->required(),
            'checked_at' => $schema->string()->nullable()->required(),
            'status_next_at' => $schema->string()->nullable()->description('When the remote status is checked next.')->required(),
            'created_at' => $schema->string()->nullable()->required(),
            'updated_at' => $schema->string()->nullable()->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var FollowUpModel $followUp */
        $followUp = $this->resource;

        return [
            'payment' => $followUp->payment->public_id,
            'name' => $followUp->name,
            'state' => $followUp->state->value,
            'attempts' => $followUp->attempts,
            'attempted_at' => $followUp->attempted_at?->toIso8601String(),
            'lease_expires_at' => $followUp->lease_expires_at?->toIso8601String(),
            'error_code' => $followUp->error_code,
            'receipt' => $followUp->receipt,
            'received_at' => $followUp->received_at?->toIso8601String(),
            'reconciliation' => $followUp->reconciliation?->value,
            'remote_delivery_state' => $followUp->remote_delivery_state,
            'remote_processor_state' => $followUp->remote_processor_state,
            'checked_at' => $followUp->checked_at?->toIso8601String(),
            'status_next_at' => $followUp->status_next_at?->toIso8601String(),
            'created_at' => $followUp->created_at?->toIso8601String(),
            'updated_at' => $followUp->updated_at?->toIso8601String(),
        ];
    }
}
