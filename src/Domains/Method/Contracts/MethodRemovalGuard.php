<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Contracts;

use Illuminate\Support\Collection;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;

/**
 * Whether a payer may remove a stored method, asked after the policy
 * allowed it: a host may keep the last method of a payer with an active
 * subscription, say. `$remaining` holds the payer's other usable methods.
 * Bind your own in `box-office.resolvers.method_removal`; the default
 * allows every removal. Bound scoped.
 */
interface MethodRemovalGuard
{
    /**
     * @param  Collection<int, MethodModel>  $remaining
     */
    public function allows(Payer $payer, MethodModel $method, Collection $remaining): bool;
}
