<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payer\Data;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Payer\Support\PayerTypes;

/**
 * Who pays: a payer type (its alias from `box-office.payers`, such as
 * `user` or `organization`), its id, and, when known, the model. Records
 * store the type and id in `payer_type`/`payer_id`; events and logs carry
 * only `key()`, never the model.
 */
final readonly class Payer
{
    public function __construct(
        public string $type,
        public string $id,
        public ?Model $model = null,
    ) {}

    /**
     * The payer a model is, under its alias.
     */
    public static function of(Model $model): self
    {
        $key = $model->getKey();

        return new self(PayerTypes::aliasFor($model), is_scalar($key) ? (string) $key : '', $model);
    }

    /**
     * `{type}:{id}`, such as `user:42`.
     */
    public function key(): string
    {
        return $this->type.':'.$this->id;
    }

    /**
     * Whether a record (`payer_type`, `payer_id`) belongs to this payer.
     */
    public function owns(Model $record): bool
    {
        $type = $record->getAttribute('payer_type');
        $id = $record->getAttribute('payer_id');

        return $type === $this->type && is_scalar($id) && (string) $id === $this->id;
    }

    public function is(self $other): bool
    {
        return $this->type === $other->type && $this->id === $other->id;
    }
}
