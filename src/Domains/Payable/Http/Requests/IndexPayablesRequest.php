<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payable\Http\Requests;

use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;
use RefactorCircus\BoxOffice\Domains\Payable\Actions\ListPayablesAction;
use RefactorCircus\BoxOffice\Domains\Payable\Data\ListPayablesData;
use RefactorCircus\BoxOffice\Domains\Payable\Resources\PayableResource;
use RefactorCircus\BoxOffice\Domains\Payable\Services\PayableRegistry;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\PayerResolver;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Http\Requests\Request;

/**
 * `GET payables/{type}`: what the payer may pay of a type. Listing needs
 * the same permission as paying (`create` on payments). An unknown type
 * fails under `payable_type`.
 */
final class IndexPayablesRequest extends Request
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
        return [
            'payable_type' => ['required', 'string', Rule::in(app(PayableRegistry::class)->types())],
        ] + ListPayablesData::rules();
    }

    /**
     * @return array<array-key, mixed>
     */
    public function validationData(): array
    {
        return [...$this->query(), 'payable_type' => $this->route('type')];
    }

    public function persist(): JsonResponse
    {
        $validated = $this->validated();
        $type = is_string($validated['payable_type'] ?? null) ? $validated['payable_type'] : '';
        $payer = app(PayerResolver::class)->forRequest($this);

        $payables = app(ListPayablesAction::class)->execute($type, $payer, ListPayablesData::fromValidated($validated));

        return PayableResource::collection($payables)->response();
    }
}
