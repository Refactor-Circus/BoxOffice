<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ListDisputesAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ListDisputesData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\DisputeResource;
use RefactorCircus\BoxOffice\Http\Requests\Request;

/**
 * `GET disputes`: every dispute, for staff with `view_disputes`
 * (`box-office.disputes.view`), filtered by `status` and `currency`.
 */
final class IndexDisputesRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', DisputeModel::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ListDisputesData::rules();
    }

    public function persist(): JsonResponse
    {
        $disputes = app(ListDisputesAction::class)->execute(ListDisputesData::fromValidated($this->validated()));

        return DisputeResource::collection($disputes)->response();
    }
}
