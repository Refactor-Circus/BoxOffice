<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ListPaymentsData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\Keystone\Actions\Action;

/**
 * Payments, newest first: one payer's, or everyone's when no payer is
 * given (staff with `view_any_payment`). Reads only, so it has no events.
 */
final class ListPaymentsAction extends Action
{
    /**
     * @return LengthAwarePaginator<int, PaymentModel>
     */
    protected function handle(ListPaymentsData $data, ?Payer $payer = null): LengthAwarePaginator
    {
        $query = PaymentModel::query()->with(['lines', 'method'])->latest()->latest('id');

        if ($payer instanceof Payer) {
            $query->where('payer_type', $payer->type)->where('payer_id', $payer->id);
        }

        if ($data->status !== null) {
            $query->where('status', $data->status);
        }

        if ($data->payableType !== null) {
            $query->where('payable_type', $data->payableType);
        }

        return $query->paginate(perPage: $data->perPage, page: $data->page);
    }
}
