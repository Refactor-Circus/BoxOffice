<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ShowPaymentAction;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentResource;

/**
 * `GET payments/{payment}`.
 */
final class ShowPaymentRequest extends PaymentRouteRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('view', $this->payment());
    }

    public function persist(): JsonResponse
    {
        return (new PaymentResource(app(ShowPaymentAction::class)->execute($this->payment())))->response();
    }
}
