<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @see \RefactorCircus\BoxOffice\BoxOffice
 */
final class BoxOffice extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \RefactorCircus\BoxOffice\BoxOffice::class;
    }
}
