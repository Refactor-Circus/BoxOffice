<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests;

use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\CancelPaymentAction;
use RefactorCircus\BoxOffice\Domains\Payment\Contracts\CancelAuthorizer;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CancelPaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentResource;
use RefactorCircus\BoxOffice\Mcp\WriteOperation;
use RefactorCircus\BoxOffice\Mcp\WriteRequest;
use RefactorCircus\BoxOffice\Support\Approvals\Definitions\CancelPaymentApproval;

/**
 * `cancel-payment-tool`: void a payment before capture, as
 * `POST payments/{payment}/cancel` does: the payment policy's `cancel` and
 * the bound `CancelAuthorizer` must both allow it. Answers the payment:
 * `canceled`, or as it is while the gateway has yet to confirm.
 */
final class CancelPaymentMcpRequest extends WriteRequest
{
    protected function authorize(): bool
    {
        $user = $this->user();

        return parent::authorize()
            && $this->allows('cancel', $this->payment())
            && (! $user instanceof Authenticatable || app(CancelAuthorizer::class)->allows($user, $this->payment()));
    }

    protected function tool(): string
    {
        return 'cancel-payment-tool';
    }

    protected function inputRules(): array
    {
        return self::paymentRules() + CancelPaymentData::rules();
    }

    protected function operation(array $validated): WriteOperation
    {
        $payment = $this->payment();
        $data = CancelPaymentData::fromValidated($validated);

        return new WriteOperation(
            CancelPaymentApproval::KEY,
            CancelPaymentApproval::parameters($payment, $data),
            static fn (): PaymentModel => app(CancelPaymentAction::class)->execute($payment, $data),
            static fn (mixed $canceled): ResponseFactory => (new PaymentResource($canceled instanceof PaymentModel ? $canceled->loadMissing(['lines', 'method']) : $canceled))->toStructuredResponse(),
        );
    }
}
