<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Exceptions;

use Illuminate\Database\Eloquent\Model;

/**
 * An append-only record (a consent, a recovery) was asked to change or go
 * away. Those records are evidence: a correction is a new row.
 */
final class ImmutableRecordException extends BoxOfficeException
{
    public static function forModel(Model $model): self
    {
        return new self(sprintf('[%s] records are append-only: they cannot be changed or deleted.', class_basename($model)));
    }
}
