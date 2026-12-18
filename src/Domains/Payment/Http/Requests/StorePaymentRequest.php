<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Http\Requests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\PayerResolver;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\CreatePaymentAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CreatePaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Support\PaymentResponse;
use RefactorCircus\BoxOffice\Http\Requests\Request;
use RefactorCircus\BoxOffice\Support\Approvals\OperationApprovals;

/**
 * `POST payments`: pay for a payable, customer-initiated. Answers `201`
 * with the payment, `402 payment_declined` or `503 gateway_unavailable`
 * with it (D-18). A caller paying for another payer (a host's payer
 * resolver may allow it) needs an approval while Guardian approvals are
 * on: `403 approval_required` until then (D-14).
 */
final class StorePaymentRequest extends Request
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

        return CreatePaymentData::rules(is_string($type) ? $type : null);
    }

    public function persist(): JsonResponse
    {
        $data = CreatePaymentData::fromValidated([...$this->validated(), 'ip_address' => $this->ip(), 'user_agent' => $this->userAgent()]);
        $user = $this->user();
        $payer = app(PayerResolver::class)->forRequest($this);

        $payment = app(OperationApprovals::class)->createPayment($this, $data, $payer,
            static fn (): PaymentModel => app(CreatePaymentAction::class)->execute($data, $payer, $user instanceof Model ? $user : null));

        return PaymentResponse::make($payment);
    }
}
