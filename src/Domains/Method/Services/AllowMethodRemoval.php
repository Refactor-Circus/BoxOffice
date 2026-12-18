<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Services;

use Illuminate\Support\Collection;
use RefactorCircus\BoxOffice\Domains\Method\Contracts\MethodRemovalGuard;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;

/**
 * The default guard: a payer may always remove a method the policy lets
 * them manage.
 */
final class AllowMethodRemoval implements MethodRemovalGuard
{
    public function allows(Payer $payer, MethodModel $method, Collection $remaining): bool
    {
        return true;
    }
}
