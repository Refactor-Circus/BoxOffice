<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Actions;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\ListRecoveriesData;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\Keystone\Actions\Action;

/**
 * Every recovery run across payments, newest first, with its payment,
 * optionally of one payment or outcome (staff with `view_operations`).
 * Reads only, so it has no events.
 */
final class ListRecoveriesAction extends Action
{
    /**
     * @return LengthAwarePaginator<int, RecoveryModel>
     */
    protected function handle(ListRecoveriesData $data): LengthAwarePaginator
    {
        $query = RecoveryModel::query()->with('payment')->latest('id');

        if ($data->payment !== null) {
            $query->whereIn('payment_id', PaymentModel::query()->select('id')->where('public_id', $data->payment));
        }

        if ($data->outcome !== null) {
            $query->where('outcome', $data->outcome->value);
        }

        return $query->paginate(perPage: $data->perPage, page: $data->page);
    }
}
