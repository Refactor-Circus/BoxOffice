<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payable\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;

/**
 * A payable type that can list what a payer may pay (`GET payables/{type}`).
 * Each item is an array or anything JSON-serialisable, shown as is.
 */
interface ListsPayables
{
    /**
     * @return LengthAwarePaginator<int, mixed>
     */
    public function list(Payer $payer, string $status, int $page): LengthAwarePaginator;
}
