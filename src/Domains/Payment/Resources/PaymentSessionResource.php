<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * A payment waiting in a gateway client session: the payment, and under
 * `session` what the gateway's client SDK needs to start (its id, client
 * payload and expiry).
 *
 * @mixin PaymentModel
 */
final class PaymentSessionResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return PaymentResource::schema($schema) + [
            'session' => $schema->object([
                'id' => $schema->string()->required(),
                'client_payload' => $schema->object()->required(),
                'expires_at' => $schema->string()->nullable()->required(),
            ])->nullable()->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var PaymentModel $payment */
        $payment = $this->resource;
        $session = $payment->encrypted_context['session'] ?? null;

        return (new PaymentResource($payment))->toArray($request) + [
            'session' => is_array($session) ? [
                'id' => $session['id'] ?? null,
                'client_payload' => $session['client_payload'] ?? [],
                'expires_at' => $session['expires_at'] ?? null,
            ] : null,
        ];
    }
}
