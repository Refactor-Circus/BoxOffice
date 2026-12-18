<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Actions;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use RefactorCircus\BoxOffice\Domains\FollowUp\Data\ListFollowUpsData;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\Keystone\Actions\Action;

/**
 * Every follow-up across payments, newest first, with its payment,
 * optionally of one payment, state or name, or only those needing an
 * operator (`unknown` or `failed`) (staff with `view_operations`). Reads
 * only, so it has no events.
 */
final class ListFollowUpsAction extends Action
{
    /**
     * @return LengthAwarePaginator<int, FollowUpModel>
     */
    protected function handle(ListFollowUpsData $data): LengthAwarePaginator
    {
        $query = FollowUpModel::query()->with('payment')->latest('id');

        if ($data->payment !== null) {
            $query->whereIn('payment_id', PaymentModel::query()->select('id')->where('public_id', $data->payment));
        }

        if ($data->state !== null) {
            $query->where('state', $data->state);
        }

        if ($data->name !== null) {
            $query->where('name', $data->name);
        }

        if ($data->needsAttention) {
            $query->whereIn('state', [FollowUpState::Unknown, FollowUpState::Failed]);
        }

        return $query->paginate(perPage: $data->perPage, page: $data->page);
    }
}
