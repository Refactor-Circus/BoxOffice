<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Http\Requests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\CancelPaymentAction;
use RefactorCircus\BoxOffice\Domains\Payment\Contracts\CancelAuthorizer;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CancelPaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Support\PaymentResponse;
use RefactorCircus\BoxOffice\Support\Approvals\OperationApprovals;

/**
 * `POST payments/{payment}/cancel`: void a payment before capture, with a
 * `reason`. The payment policy's `cancel` and the bound `CancelAuthorizer`
 * must both allow it. Answers `200` with the canceled payment, or `202`
 * with the payment as it is while the gateway has yet to confirm the
 * void; `422` when it can no longer be voided or the gateway cannot void
 * (`operation_not_supported`). Staff voiding another payer's payment need
 * an approval while Guardian approvals are on (`403 approval_required`,
 * D-14).
 */
final class CancelPaymentRequest extends PaymentRouteRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return parent::authorize()
            && $this->allows('cancel', $this->payment())
            && (! $user instanceof Authenticatable || app(CancelAuthorizer::class)->allows($user, $this->payment()));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return CancelPaymentData::rules();
    }

    public function persist(): JsonResponse
    {
        $payment = $this->payment();
        $data = CancelPaymentData::fromValidated($this->validated());

        $payment = app(OperationApprovals::class)->cancel($this, $payment, $data,
            static fn (): PaymentModel => app(CancelPaymentAction::class)->execute($payment, $data));

        return PaymentResponse::make($payment, $payment->status === PaymentStatus::Canceled ? 200 : 202);
    }
}
