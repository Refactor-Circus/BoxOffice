<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Http\Requests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\CreateRefundAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CreateRefundData;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\RefundResource;

/**
 * `POST payments/{payment}/refunds`: refund captured funds, all that is
 * refundable or `amount`, with a `reason` and `metadata`. Answers `201`
 * with the refund in whatever status it reached (`succeeded`, `pending`
 * until the gateway confirms it, `failed`, `unknown`); `422` when the
 * payment has nothing to refund, the amount is too high (`amount`), in
 * another currency (`currency_mismatch`) or the gateway cannot refund
 * (`operation_not_supported`); `503 gateway_unavailable` when nothing
 * reached the gateway.
 */
final class StoreRefundRequest extends PaymentRouteRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('refund', $this->payment());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return CreateRefundData::rules();
    }

    public function persist(): JsonResponse
    {
        $user = $this->user();
        $refund = app(CreateRefundAction::class)->execute($this->payment(), CreateRefundData::fromValidated($this->validated()), $user instanceof Model ? $user : null);

        return (new RefundResource($refund))->response()->setStatusCode(201);
    }
}
