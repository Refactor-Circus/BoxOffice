<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ListRefundsAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ListRefundsData;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\RefundResource;

/**
 * `GET payments/{payment}/refunds`: the payment's refunds, for whoever may
 * see the payment.
 */
final class IndexRefundsRequest extends PaymentRouteRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('view', $this->payment());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ListRefundsData::rules();
    }

    public function persist(): JsonResponse
    {
        $refunds = app(ListRefundsAction::class)->execute($this->payment(), ListRefundsData::fromValidated($this->validated()));

        return RefundResource::collection($refunds)->response();
    }
}
