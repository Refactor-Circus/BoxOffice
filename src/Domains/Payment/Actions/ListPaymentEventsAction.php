<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ListPaymentEventsData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\Keystone\Actions\Action;

/**
 * A payment's timeline: the gateway events about it (matched by its
 * merchant reference, or by its gateway reference as the event's own or
 * original reference), oldest first, in its gateway scope. Captures and
 * refunds are events of the payment too, so they appear here. Reads only,
 * so it has no events.
 */
final class ListPaymentEventsAction extends Action
{
    /**
     * @return LengthAwarePaginator<int, GatewayEventModel>
     */
    protected function handle(PaymentModel $payment, ListPaymentEventsData $data): LengthAwarePaginator
    {
        return GatewayEventModel::query()
            ->where('gateway', $payment->gateway)
            ->where(function (Builder $query) use ($payment): void {
                $query->where('merchant_reference', $payment->merchant_reference);

                if ($payment->reference !== null) {
                    $query->orWhere('reference', $payment->reference)->orWhere('original_reference', $payment->reference);
                }
            })
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->paginate(perPage: $data->perPage, page: $data->page);
    }
}
