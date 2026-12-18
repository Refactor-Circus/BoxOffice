<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ListRefundsData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\Keystone\Actions\Action;

/**
 * A payment's refunds, newest first, whatever their origin and status.
 * Reads only, so it has no events.
 */
final class ListRefundsAction extends Action
{
    /**
     * @return LengthAwarePaginator<int, RefundModel>
     */
    protected function handle(PaymentModel $payment, ListRefundsData $data): LengthAwarePaginator
    {
        return RefundModel::query()
            ->where('payment_id', $payment->id)
            ->with('payment')
            ->latest()
            ->latest('id')
            ->paginate(perPage: $data->perPage, page: $data->page);
    }
}
