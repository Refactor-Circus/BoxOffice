<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Database\Factories\RecoveryFactory;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Exceptions\ImmutableRecordException;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * The audit of one operator recovery run, previewed or applied: who, on
 * what evidence, the state before, what the gateway said, and the outcome.
 *
 * Append-only: updating or deleting a recovery throws
 * `ImmutableRecordException`. It has `created_at` only. The guard is on the
 * model: a query-builder update bypasses it, so the package never issues
 * one.
 *
 * @property int $id
 * @property int $payment_id
 * @property string $subject_type
 * @property string $subject_id
 * @property string $operation
 * @property string $actor
 * @property string $evidence
 * @property array<string, mixed> $previous_state
 * @property array<string, mixed>|null $gateway_view
 * @property string $outcome
 * @property list<string>|null $keys
 * @property Carbon|null $created_at
 * @property-read PaymentModel $payment
 */
final class RecoveryModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<RecoveryFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'payment_id',
        'subject_type',
        'subject_id',
        'operation',
        'actor',
        'evidence',
        'previous_state',
        'gateway_view',
        'outcome',
        'keys',
    ];

    public function getTable(): string
    {
        return Tables::name('recoveries');
    }

    public function getConnectionName(): ?string
    {
        return $this->connection === null ? Tables::connection() : parent::getConnectionName();
    }

    /**
     * @return BelongsTo<PaymentModel, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(PaymentModel::class, 'payment_id');
    }

    protected static function booted(): void
    {
        self::updating(static fn (self $recovery): never => throw ImmutableRecordException::forModel($recovery));
        self::deleting(static fn (self $recovery): never => throw ImmutableRecordException::forModel($recovery));
    }

    protected static function newFactory(): RecoveryFactory
    {
        return RecoveryFactory::new();
    }

    protected function casts(): array
    {
        return [
            'payment_id' => 'integer',
            'previous_state' => 'array',
            'gateway_view' => 'array',
            'keys' => 'array',
        ];
    }
}
