<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\BoxOffice\Domains\Method\Enums\SetupStatus;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * A method setup as the API shows it: its public id, status, method type,
 * the next action while one is needed, the saved method once it succeeded,
 * and the failure code when it failed. The gateway's reference, the
 * request key and the encrypted context never appear.
 *
 * @mixin MethodSetupModel
 */
final class MethodSetupResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The setup\'s public id (seti_...).')->required(),
            'status' => $schema->string()->enum(array_map(static fn (SetupStatus $status): string => $status->value, SetupStatus::cases()))->required(),
            'type' => $schema->string()->required(),
            'gateway' => $schema->string()->required(),
            'next_action' => $schema->object()->nullable()->description('While requires_action: type and the client SDK payload; post its result to confirm.')->required(),
            'method' => $schema->object(MethodResource::schema($schema))->nullable()->description('The saved method, once succeeded.')->required(),
            'failure' => $schema->object()->nullable()->description('When failed: the code.')->required(),
            'created_at' => $schema->string()->nullable()->required(),
            'updated_at' => $schema->string()->nullable()->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var MethodSetupModel $setup */
        $setup = $this->resource;
        $method = $setup->status === SetupStatus::Succeeded && $setup->method_id !== null ? $setup->method : null;

        return [
            'id' => $setup->public_id,
            'status' => $setup->status->value,
            'type' => $setup->type,
            'gateway' => $setup->gateway,
            'next_action' => $setup->status === SetupStatus::RequiresAction ? $setup->next_action : null,
            'method' => $method instanceof MethodModel ? (new MethodResource($method))->toArray($request) : null,
            'failure' => $setup->status === SetupStatus::Failed ? ['code' => $setup->failure_code] : null,
            'created_at' => $setup->created_at?->toIso8601String(),
            'updated_at' => $setup->updated_at?->toIso8601String(),
        ];
    }
}
