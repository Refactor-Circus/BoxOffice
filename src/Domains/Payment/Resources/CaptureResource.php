<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * One capture of a payment: its public id, the payment's, who made it
 * (`package` or `external`), the amount as `{value, currency}`, whether it
 * was the last, its status, the gateway's reference and why it failed.
 *
 * @mixin CaptureModel
 */
final class CaptureResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The capture\'s public id (cap_...).')->required(),
            'payment_id' => $schema->string()->description('The payment\'s public id.')->required(),
            'origin' => $schema->string()->enum(['package', 'external'])->required(),
            'amount' => $schema->object(['value' => $schema->integer()->required(), 'currency' => $schema->string()->required()])->required(),
            'final' => $schema->boolean()->required(),
            'status' => $schema->string()->enum(array_map(static fn (CaptureStatus $status): string => $status->value, CaptureStatus::cases()))->required(),
            'reference' => $schema->string()->nullable()->description('The gateway\'s reference for the capture.')->required(),
            'failure_code' => $schema->string()->nullable()->required(),
            'created_at' => $schema->string()->nullable()->required(),
            'updated_at' => $schema->string()->nullable()->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var CaptureModel $capture */
        $capture = $this->resource;

        return [
            'id' => $capture->public_id,
            'payment_id' => $capture->payment->public_id,
            'origin' => $capture->origin->value,
            'amount' => $capture->money()->toArray(),
            'final' => $capture->final,
            'status' => $capture->status->value,
            'reference' => $capture->reference,
            'failure_code' => $capture->failure_code,
            'created_at' => $capture->created_at?->toIso8601String(),
            'updated_at' => $capture->updated_at?->toIso8601String(),
        ];
    }
}
