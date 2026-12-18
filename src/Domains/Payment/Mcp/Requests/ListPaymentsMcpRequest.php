<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ListPaymentsAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ListPaymentsData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentResource;
use RefactorCircus\BoxOffice\Mcp\Request;

/**
 * `list-payments-tool`: the caller's own payments, or everyone's with
 * `view_any_payment` (and authorization on), as `GET payments` answers.
 */
final class ListPaymentsMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', PaymentModel::class);
    }

    protected function rules(): array
    {
        return ListPaymentsData::rules();
    }

    protected function respond(array $validated): ResponseFactory
    {
        $everyone = config('box-office.authorization.enabled') === true && $this->holds('view_any_payment');

        $payments = app(ListPaymentsAction::class)->execute(ListPaymentsData::fromValidated($validated), $everyone ? null : $this->payer());

        return PaymentResource::collection($payments)->toStructuredResponse();
    }
}
