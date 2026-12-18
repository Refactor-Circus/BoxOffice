<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Actions;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use RefactorCircus\BoxOffice\Domains\Method\Data\ListMethodsData;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\Keystone\Actions\Action;

/**
 * One payer's stored methods, newest first, removed ones left out and
 * disabled ones included (shown as disabled). Reads only, so it has no
 * events.
 */
final class ListMethodsAction extends Action
{
    /**
     * @return LengthAwarePaginator<int, MethodModel>
     */
    protected function handle(ListMethodsData $data, Payer $payer): LengthAwarePaginator
    {
        $query = MethodModel::query()
            ->where('payer_type', $payer->type)
            ->where('payer_id', $payer->id)
            ->latest()
            ->latest('id');

        if ($data->type !== null) {
            $query->where('type', $data->type);
        }

        return $query->paginate(perPage: $data->perPage, page: $data->page);
    }
}
