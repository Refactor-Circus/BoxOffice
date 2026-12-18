<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\BoxOffice\Domains\Payable\Services\PayableRegistry;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentLineModel;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * One line of a payment: the payable's key, description, quantity and
 * amount, plus what the payable presents of it under `display`.
 *
 * @mixin PaymentLineModel
 */
final class PaymentLineResource extends JsonResource
{
    /**
     * The payable type the lines belong to, so each line need not load its
     * payment.
     */
    public ?string $payableType = null;

    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'key' => $schema->string()->required(),
            'description' => $schema->string()->nullable()->required(),
            'quantity' => $schema->integer()->required(),
            'amount' => $schema->object(['value' => $schema->integer()->required(), 'currency' => $schema->string()->required()])->required(),
            'display' => $schema->object()->description('The line as its payable presents it.')->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var PaymentLineModel $line */
        $line = $this->resource;
        $registry = app(PayableRegistry::class);
        $type = $this->payableType ?? $line->payment->payable_type;

        return [
            'key' => $line->payable_key,
            'description' => $line->description,
            'quantity' => $line->quantity,
            'amount' => $line->money()->toArray(),
            'display' => $registry->has($type) ? $registry->get($type)->present($line) : [],
        ];
    }
}
