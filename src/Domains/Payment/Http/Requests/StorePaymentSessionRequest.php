<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Http\Requests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\PayerResolver;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\CreatePaymentSessionAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CreatePaymentSessionData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentSessionResource;
use RefactorCircus\BoxOffice\Domains\Payment\Support\PaymentResponse;
use RefactorCircus\BoxOffice\Http\Requests\Request;

/**
 * `POST payments/sessions`: a payment the shopper completes in the
 * gateway's client session. Answers `201` with the payment and its
 * session, or `503 gateway_unavailable`.
 */
final class StorePaymentSessionRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('create', PaymentModel::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $type = $this->input('payable_type');

        return CreatePaymentSessionData::rules(is_string($type) ? $type : null);
    }

    public function persist(): JsonResponse
    {
        $data = CreatePaymentSessionData::fromValidated([...$this->validated(), 'ip_address' => $this->ip(), 'user_agent' => $this->userAgent()]);
        $user = $this->user();

        $payment = app(CreatePaymentSessionAction::class)->execute($data, app(PayerResolver::class)->forRequest($this), $user instanceof Model ? $user : null);

        return PaymentResponse::make($payment, 201, new PaymentSessionResource($payment));
    }
}
