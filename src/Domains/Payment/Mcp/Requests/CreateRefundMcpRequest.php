<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests;

use Illuminate\Database\Eloquent\Model;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\CreateRefundAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CreateRefundData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\RefundResource;
use RefactorCircus\BoxOffice\Mcp\WriteOperation;
use RefactorCircus\BoxOffice\Mcp\WriteRequest;
use RefactorCircus\BoxOffice\Support\Approvals\ApprovalAmounts;
use RefactorCircus\BoxOffice\Support\Approvals\Definitions\CreateRefundApproval;

/**
 * `create-refund-tool`: refund captured funds, as
 * `POST payments/{payment}/refunds` does. Without an amount it refunds all
 * that remains, pinned in the approval.
 */
final class CreateRefundMcpRequest extends WriteRequest
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('refund', $this->payment());
    }

    protected function tool(): string
    {
        return 'create-refund-tool';
    }

    protected function inputRules(): array
    {
        return self::paymentRules() + CreateRefundData::rules();
    }

    protected function operation(array $validated): WriteOperation
    {
        $caller = $this->caller();
        $payment = $this->payment();
        $data = ApprovalAmounts::refund($payment, CreateRefundData::fromValidated($validated));

        return new WriteOperation(
            CreateRefundApproval::KEY,
            CreateRefundApproval::parameters($payment, $data, ApprovalAmounts::of($data->amount, $payment)),
            static fn (): RefundModel => app(CreateRefundAction::class)->execute($payment, $data, $caller instanceof Model ? $caller : null),
            static fn (mixed $refund): ResponseFactory => (new RefundResource($refund))->toStructuredResponse(),
        );
    }
}
