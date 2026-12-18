<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Fixtures\Methods;

use Illuminate\Support\Collection;
use RefactorCircus\BoxOffice\Domains\Method\Contracts\MethodRemovalGuard;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;

/**
 * A host guard: a payer keeps at least one usable method.
 */
final class KeepsLastMethod implements MethodRemovalGuard
{
    /**
     * What the guard was last asked.
     *
     * @var array{payer: Payer, method: MethodModel, remaining: Collection<int, MethodModel>}|null
     */
    public static ?array $asked = null;

    public function allows(Payer $payer, MethodModel $method, Collection $remaining): bool
    {
        self::$asked = ['payer' => $payer, 'method' => $method, 'remaining' => $remaining];

        return $remaining->isNotEmpty();
    }
}
