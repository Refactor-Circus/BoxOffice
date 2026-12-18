<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ListDisputesData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\Keystone\Actions\Action;

/**
 * Every dispute, newest first, with its payment, optionally of one status
 * or currency (staff with `view_disputes`). Reads only, so it has no
 * events.
 */
final class ListDisputesAction extends Action
{
    /**
     * @return LengthAwarePaginator<int, DisputeModel>
     */
    protected function handle(ListDisputesData $data): LengthAwarePaginator
    {
        $query = DisputeModel::query()->with('payment')->latest()->latest('id');

        if ($data->status !== null) {
            $query->where('status', $data->status);
        }

        if ($data->currency !== null) {
            $query->where('currency', strtoupper($data->currency));
        }

        return $query->paginate(perPage: $data->perPage, page: $data->page);
    }
}
