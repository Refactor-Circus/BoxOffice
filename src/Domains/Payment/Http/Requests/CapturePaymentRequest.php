<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Http\Requests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\CapturePaymentAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CapturePaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\CaptureResource;
use RefactorCircus\BoxOffice\Support\Approvals\OperationApprovals;

/**
 * `POST payments/{payment}/captures`: capture an authorised payment, all
 * of what is capturable or `amount`, `final` to release the rest. Answers
 * `201` with the capture in whatever status it reached (`succeeded`,
 * `pending` until the gateway confirms it, `failed`, `unknown`); `422`
 * when the payment cannot be captured, the amount is too high
 * (`amount`), in another currency (`currency_mismatch`) or the gateway
 * cannot capture (`operation_not_supported`); `503 gateway_unavailable`
 * when nothing reached the gateway. Staff capturing another payer's
 * payment need an approval while Guardian approvals are on (`403
 * approval_required`, D-14).
 */
final class CapturePaymentRequest extends PaymentRouteRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('capture', $this->payment());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return CapturePaymentData::rules();
    }

    public function persist(): JsonResponse
    {
        $user = $this->user();
        $actor = $user instanceof Model ? $user : null;
        $payment = $this->payment();

        $capture = app(OperationApprovals::class)->capture($this, $payment, CapturePaymentData::fromValidated($this->validated()),
            static fn (CapturePaymentData $data): CaptureModel => app(CapturePaymentAction::class)->execute($payment, $data, $actor));

        return (new CaptureResource($capture))->response()->setStatusCode(201);
    }
}
