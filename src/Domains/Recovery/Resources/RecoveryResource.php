<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\BoxOffice\Domains\Recovery\Enums\RecoveryOutcome;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * One recovery run, previewed, refused or applied: the payment's public id,
 * what it was about, the operator and their evidence, the state before,
 * what the gateway said, the outcome, and the keys a rotation touched.
 *
 * @mixin RecoveryModel
 */
final class RecoveryResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'payment' => $schema->string()->description('The payment\'s public id.')->required(),
            'subject_type' => $schema->string()->description('What was recovered: payment, follow_up, capture or refund.')->required(),
            'subject_id' => $schema->string()->description('Its public id (a follow-up: payment id:name).')->required(),
            'operation' => $schema->string()->description('What the run did, such as payment.absent or release_claims.')->required(),
            'actor' => $schema->string()->description('The operator who ran it.')->required(),
            'evidence' => $schema->string()->description('What the operator checked before running it.')->required(),
            'outcome' => $schema->string()->enum(array_map(static fn (RecoveryOutcome $outcome): string => $outcome->value, RecoveryOutcome::cases()))->required(),
            'previous_state' => $schema->object()->description('The subject\'s state before the run.')->required(),
            'gateway_view' => $schema->object()->nullable()->description('What the gateway reported, when it was asked.')->required(),
            'keys' => $schema->array()->items($schema->string())->nullable()->required(),
            'created_at' => $schema->string()->nullable()->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var RecoveryModel $recovery */
        $recovery = $this->resource;

        return [
            'payment' => $recovery->payment->public_id,
            'subject_type' => $recovery->subject_type,
            'subject_id' => $recovery->subject_id,
            'operation' => $recovery->operation,
            'actor' => $recovery->actor,
            'evidence' => $recovery->evidence,
            'outcome' => $recovery->outcome,
            'previous_state' => $recovery->previous_state,
            'gateway_view' => $recovery->gateway_view,
            'keys' => $recovery->keys,
            'created_at' => $recovery->created_at?->toIso8601String(),
        ];
    }
}
