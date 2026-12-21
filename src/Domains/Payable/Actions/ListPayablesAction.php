<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payable\Actions;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Payable\Contracts\ListsPayables;
use RefactorCircus\BoxOffice\Domains\Payable\Data\ListPayablesData;
use RefactorCircus\BoxOffice\Domains\Payable\Services\PayableRegistry;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\Keystone\Actions\Action;

/**
 * What a payer may pay of one payable type, as the type lists it. Reads
 * only, so it has no events. A type that cannot list fails under
 * `payable_type`.
 */
final class ListPayablesAction extends Action
{
    public function __construct(private readonly PayableRegistry $payables) {}

    /**
     * @return LengthAwarePaginator<int, mixed>
     */
    protected function handle(string $type, Payer $payer, ListPayablesData $data): LengthAwarePaginator
    {
        $payable = $this->payables->get($type);

        if (! $payable instanceof ListsPayables) {
            throw ValidationException::withMessages(['payable_type' => sprintf('The [%s] payables cannot be listed.', $type)]);
        }

        return $payable->list($payer, $data->status, $data->page);
    }
}
