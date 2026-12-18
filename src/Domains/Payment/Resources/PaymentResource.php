<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentLineModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * A payment as the API shows it: its public id, status, amounts as
 * `{value, currency}`, what it pays for (its lines, when loaded), the
 * method used (a stored method's public id, type, brand, last four and
 * expiry; never a token), the next action while one is needed, why it
 * failed, and its captures, refunds and disputes when loaded. Internal
 * ids, the request key, tokens and the encrypted context never appear.
 *
 * @mixin PaymentModel
 */
final class PaymentResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        $money = fn (): Type => $schema->object(['value' => $schema->integer()->required(), 'currency' => $schema->string()->required()]);

        return [
            'id' => $schema->string()->description('The payment\'s public id (pay_...).')->required(),
            'merchant_reference' => $schema->string()->required(),
            'status' => $schema->string()->enum(array_map(static fn (PaymentStatus $status): string => $status->value, PaymentStatus::cases()))->required(),
            'payable_type' => $schema->string()->required(),
            'amount' => $money()->required(),
            'amount_capturable' => $money()->required(),
            'amount_captured' => $money()->required(),
            'amount_refunded' => $money()->required(),
            'amount_disputed' => $money()->required(),
            'capture_method' => $schema->string()->enum(['automatic', 'manual'])->required(),
            'setup_future_usage' => $schema->string()->enum(['none', 'on_session', 'off_session'])->required(),
            'initiator' => $schema->string()->enum(['customer', 'merchant'])->required(),
            'stored_credential_usage' => $schema->string()->enum(['none', 'first', 'subsequent'])->required(),
            'agreement' => $schema->string()->nullable()->required(),
            'gateway' => $schema->string()->required(),
            'reference' => $schema->string()->nullable()->description('The gateway\'s reference for the payment.')->required(),
            'method' => $schema->object()->nullable()->description('The method used: id (a stored method), type, brand, last_four, expiry_month, expiry_year.')->required(),
            'next_action' => $schema->object()->nullable()->description('While requires_action: type and the client SDK payload.')->required(),
            'failure' => $schema->object()->nullable()->description('When failed: code and a message safe to show the shopper.')->required(),
            'lines' => $schema->array()->items($schema->object(PaymentLineResource::schema($schema)))->description('When loaded.'),
            'captures' => $schema->array()->items($schema->object(CaptureResource::schema($schema)))->description('When loaded.'),
            'refunds' => $schema->array()->items($schema->object(RefundResource::schema($schema)))->description('When loaded.'),
            'disputes' => $schema->array()->items($schema->object(DisputeResource::schema($schema)))->description('When loaded.'),
            'succeeded_at' => $schema->string()->nullable()->required(),
            'canceled_at' => $schema->string()->nullable()->required(),
            'failed_at' => $schema->string()->nullable()->required(),
            'created_at' => $schema->string()->nullable()->required(),
            'updated_at' => $schema->string()->nullable()->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var PaymentModel $payment */
        $payment = $this->resource;

        return [
            'id' => $payment->public_id,
            'merchant_reference' => $payment->merchant_reference,
            'status' => $payment->status->value,
            'payable_type' => $payment->payable_type,
            'amount' => $payment->money()->toArray(),
            'amount_capturable' => $payment->money('amount_capturable_minor')->toArray(),
            'amount_captured' => $payment->money('amount_captured_minor')->toArray(),
            'amount_refunded' => $payment->money('amount_refunded_minor')->toArray(),
            'amount_disputed' => $payment->money('amount_disputed_minor')->toArray(),
            'capture_method' => $payment->capture_method->value,
            'setup_future_usage' => $payment->setup_future_usage->value,
            'initiator' => $payment->initiator->value,
            'stored_credential_usage' => $payment->stored_credential_usage->value,
            'agreement' => $payment->agreement?->value,
            'gateway' => $payment->gateway,
            'reference' => $payment->reference,
            'method' => $this->method($payment),
            'next_action' => $payment->status === PaymentStatus::RequiresAction ? $payment->next_action : null,
            'failure' => $payment->status === PaymentStatus::Failed ? ['code' => $payment->failure_code, 'message' => $payment->failure_message] : null,
            'lines' => $this->whenLoaded('lines', fn (): array => $payment->lines->map(function (PaymentLineModel $line) use ($payment, $request): array {
                $resource = new PaymentLineResource($line);
                $resource->payableType = $payment->payable_type;

                return $resource->toArray($request);
            })->all()),
            'captures' => $this->whenLoaded('captures', fn (): array => $payment->captures->map(fn (CaptureModel $capture): array => (new CaptureResource($capture->setRelation('payment', $payment)))->toArray($request))->all()),
            'refunds' => $this->whenLoaded('refunds', fn (): array => $payment->refunds->map(fn (RefundModel $refund): array => (new RefundResource($refund->setRelation('payment', $payment)))->toArray($request))->all()),
            'disputes' => $this->whenLoaded('disputes', fn (): array => $payment->disputes->map(fn (DisputeModel $dispute): array => (new DisputeResource($dispute->setRelation('payment', $payment)))->toArray($request))->all()),
            'succeeded_at' => $payment->succeeded_at?->toIso8601String(),
            'canceled_at' => $payment->canceled_at?->toIso8601String(),
            'failed_at' => $payment->failed_at?->toIso8601String(),
            'created_at' => $payment->created_at?->toIso8601String(),
            'updated_at' => $payment->updated_at?->toIso8601String(),
        ];
    }

    /**
     * The stored method used, or what the gateway reported of a new one.
     *
     * @return array<string, mixed>|null
     */
    private function method(PaymentModel $payment): ?array
    {
        $method = $payment->method_id === null ? null : $payment->method;

        if ($method instanceof MethodModel) {
            return [
                'id' => $method->public_id,
                'type' => $method->type,
                'brand' => $method->brand,
                'last_four' => $method->last4,
                'expiry_month' => $method->exp_month,
                'expiry_year' => $method->exp_year,
            ];
        }

        $summary = $payment->method_summary;

        if ($summary === null) {
            return $payment->method_type === null ? null : ['id' => null, 'type' => $payment->method_type, 'brand' => null, 'last_four' => null, 'expiry_month' => null, 'expiry_year' => null];
        }

        return [
            'id' => null,
            'type' => $summary['type'] ?? $payment->method_type,
            'brand' => $summary['brand'] ?? null,
            'last_four' => $summary['last_four'] ?? null,
            'expiry_month' => $summary['expiry_month'] ?? null,
            'expiry_year' => $summary['expiry_year'] ?? null,
        ];
    }
}
