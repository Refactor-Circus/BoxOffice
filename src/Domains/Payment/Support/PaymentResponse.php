<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Support;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentResult;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentResource;
use RefactorCircus\BoxOffice\Support\Problems\Problem;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * How the API answers with a payment (D-18): the resource with the given
 * status (`201` when created) in whatever status the payment reached,
 * except a failed one: `402 payment_declined` when the gateway refused it,
 * `503 gateway_unavailable` when nothing reached the gateway. Both problem
 * documents carry the payment under `payment`, so the client sees what was
 * recorded; a retry needs a new `Idempotency-Key` (a failed payment is
 * terminal).
 */
final class PaymentResponse
{
    public static function make(PaymentModel $payment, int $status = 201, ?JsonResource $resource = null): JsonResponse
    {
        $payment->loadMissing(['lines', 'method']);
        $resource ??= new PaymentResource($payment);

        if ($payment->status !== PaymentStatus::Failed) {
            return $resource->response()->setStatusCode($status);
        }

        $body = ['payment' => $resource->resolve(request())];

        if ($payment->failure_code === PaymentResult::GATEWAY_UNAVAILABLE) {
            return Problem::make('gateway_unavailable', 503, $payment->failure_message)->with($body)->toResponse();
        }

        return Problem::make('payment_declined', 402, $payment->failure_message)->with($body)->toResponse();
    }
}
