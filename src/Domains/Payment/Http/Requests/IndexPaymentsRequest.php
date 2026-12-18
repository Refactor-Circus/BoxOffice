<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\PayerResolver;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ListPaymentsAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ListPaymentsData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentResource;
use RefactorCircus\BoxOffice\Http\Requests\Request;

/**
 * `GET payments`: the caller's own payments, or everyone's with
 * `view_any_payment`. With authorization off every caller would hold that
 * ability, so the listing then stays narrowed to the caller's own.
 */
final class IndexPaymentsRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', PaymentModel::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ListPaymentsData::rules();
    }

    public function persist(): JsonResponse
    {
        $everyone = config('box-office.authorization.enabled') === true && $this->holds('view_any_payment');
        $payer = $everyone ? null : app(PayerResolver::class)->forRequest($this);

        $payments = app(ListPaymentsAction::class)->execute(ListPaymentsData::fromValidated($this->validated()), $payer);

        return PaymentResource::collection($payments)->response();
    }
}
