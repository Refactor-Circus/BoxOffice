<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Concerns;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Support\PublicId;

/**
 * A model addressed by a prefixed ULID `public_id` (`pay_01jf...`): one is
 * generated when the record is created, unless it was given one, and routes
 * bind the model by it. The model names its prefix in `PUBLIC_ID_PREFIX`.
 *
 * @phpstan-require-extends Model
 */
trait HasPublicId
{
    public static function bootHasPublicId(): void
    {
        static::creating(static function (Model $model): void {
            if (! is_string($model->getAttribute('public_id')) || $model->getAttribute('public_id') === '') {
                $model->setAttribute('public_id', PublicId::generate(static::PUBLIC_ID_PREFIX));
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
