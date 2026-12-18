<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Recovery\Actions\ListRecoveriesAction;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\ListRecoveriesData;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Resources\RecoveryResource;
use RefactorCircus\BoxOffice\Http\Requests\Request;

/**
 * `GET recoveries`: every recovery run across payments, for staff with
 * `view_operations` (`box-office.operations.view`), filtered by `payment`
 * and `outcome`. Recoveries are still run only from the console.
 */
final class IndexRecoveriesRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', RecoveryModel::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ListRecoveriesData::rules();
    }

    public function persist(): JsonResponse
    {
        $recoveries = app(ListRecoveriesAction::class)->execute(ListRecoveriesData::fromValidated($this->validated()));

        return RecoveryResource::collection($recoveries)->response();
    }
}
