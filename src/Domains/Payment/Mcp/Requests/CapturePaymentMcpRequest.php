<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests;

use Illuminate\Database\Eloquent\Model;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\CapturePaymentAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CapturePaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\CaptureResource;
use RefactorCircus\BoxOffice\Mcp\WriteOperation;
use RefactorCircus\BoxOffice\Mcp\WriteRequest;
use RefactorCircus\BoxOffice\Support\Approvals\ApprovalAmounts;
use RefactorCircus\BoxOffice\Support\Approvals\Definitions\CapturePaymentApproval;

/**
 * `capture-payment-tool`: capture an authorised payment, as
 * `POST payments/{payment}/captures` does. Without an amount it captures
 * all that remains, pinned in the approval.
 */
final class CapturePaymentMcpRequest extends WriteRequest
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('capture', $this->payment());
    }

    protected function tool(): string
    {
        return 'capture-payment-tool';
    }

    protected function inputRules(): array
    {
        return self::paymentRules() + CapturePaymentData::rules();
    }

    protected function operation(array $validated): WriteOperation
    {
        $caller = $this->caller();
        $payment = $this->payment();
        $data = ApprovalAmounts::capture($payment, CapturePaymentData::fromValidated($validated));

        return new WriteOperation(
            CapturePaymentApproval::KEY,
            CapturePaymentApproval::parameters($payment, $data, ApprovalAmounts::of($data->amount, $payment)),
            static fn (): CaptureModel => app(CapturePaymentAction::class)->execute($payment, $data, $caller instanceof Model ? $caller : null),
            static fn (mixed $capture): ResponseFactory => (new CaptureResource($capture))->toStructuredResponse(),
        );
    }
}
