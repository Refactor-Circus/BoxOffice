<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Actions;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use RefactorCircus\BoxOffice\Domains\Webhook\Data\ListGatewayEventsData;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\Keystone\Actions\Action;

/**
 * The webhook inbox, newest first, optionally of one status, category or
 * gateway (staff with `view_events`). Reads only, so it has no events.
 */
final class ListGatewayEventsAction extends Action
{
    /**
     * @return LengthAwarePaginator<int, GatewayEventModel>
     */
    protected function handle(ListGatewayEventsData $data): LengthAwarePaginator
    {
        $query = GatewayEventModel::query()->latest('id');

        if ($data->status !== null) {
            $query->where('status', $data->status);
        }

        if ($data->category !== null) {
            $query->where('category', $data->category);
        }

        if ($data->gateway !== null) {
            $query->where('gateway', $data->gateway);
        }

        return $query->paginate(perPage: $data->perPage, page: $data->page);
    }
}
