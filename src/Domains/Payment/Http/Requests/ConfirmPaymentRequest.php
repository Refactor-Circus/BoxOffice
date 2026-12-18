<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ConfirmPaymentAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ConfirmPaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Support\PaymentResponse;

/**
 * `POST payments/{payment}/confirm`: the client SDK's result after a next
 * action. Answers `200` with the payment, or `402 payment_declined`.
 */
final class ConfirmPaymentRequest extends PaymentRouteRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('update', $this->payment());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ConfirmPaymentData::rules();
    }

    public function persist(): JsonResponse
    {
        $payment = app(ConfirmPaymentAction::class)->execute($this->payment(), ConfirmPaymentData::fromValidated($this->validated()));

        return PaymentResponse::make($payment, 200);
    }
}
