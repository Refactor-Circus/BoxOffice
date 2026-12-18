<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\FollowUp\Actions\ListFollowUpsAction;
use RefactorCircus\BoxOffice\Domains\FollowUp\Data\ListFollowUpsData;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\FollowUp\Resources\FollowUpResource;
use RefactorCircus\BoxOffice\Http\Requests\Request;

/**
 * `GET follow-ups`: every payment's follow-ups, for staff with
 * `view_operations` (`box-office.operations.view`), filtered by `payment`,
 * `state`, `name` and `needs_attention`.
 */
final class IndexFollowUpsRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', FollowUpModel::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ListFollowUpsData::rules();
    }

    public function persist(): JsonResponse
    {
        $followUps = app(ListFollowUpsAction::class)->execute(ListFollowUpsData::fromValidated($this->validated()));

        return FollowUpResource::collection($followUps)->response();
    }
}
