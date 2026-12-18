<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payable\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use JsonSerializable;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * One item a payable type lists, shown as the type gave it: an array, an
 * `Arrayable` or anything JSON-serialisable.
 */
final class PayableResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [];
    }

    /**
     * @return array<array-key, mixed>
     */
    public function toArray(Request $request): array
    {
        $item = $this->resource;

        if ($item instanceof Arrayable) {
            return $item->toArray();
        }

        if ($item instanceof JsonSerializable) {
            $item = $item->jsonSerialize();
        }

        return is_array($item) ? $item : ['value' => $item];
    }
}
