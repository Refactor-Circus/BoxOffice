<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payable\Mcp\Requests;

use Illuminate\Validation\Rule;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\BoxOffice\Domains\Payable\Actions\ListPayablesAction;
use RefactorCircus\BoxOffice\Domains\Payable\Data\ListPayablesData;
use RefactorCircus\BoxOffice\Domains\Payable\Resources\PayableResource;
use RefactorCircus\BoxOffice\Domains\Payable\Services\PayableRegistry;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Mcp\Request;

/**
 * `list-payables-tool`: what the caller's payer may pay of a type, as
 * `GET payables/{type}` answers. Listing needs the same permission as
 * paying.
 */
final class ListPayablesMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('create', PaymentModel::class);
    }

    protected function rules(): array
    {
        return [
            'payable_type' => ['required', 'string', Rule::in(app(PayableRegistry::class)->types())],
        ] + ListPayablesData::rules();
    }

    protected function respond(array $validated): ResponseFactory
    {
        $type = is_string($validated['payable_type'] ?? null) ? $validated['payable_type'] : '';
        $payables = app(ListPayablesAction::class)->execute($type, $this->payer(), ListPayablesData::fromValidated($validated));

        return PayableResource::collection($payables)->toStructuredResponse();
    }
}
