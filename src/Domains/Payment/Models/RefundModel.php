<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Database\Factories\RefundFactory;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Origin;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\RefundStatus;
use RefactorCircus\BoxOffice\Support\Concerns\HasPublicId;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Support\PublicId;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * One refund of a payment's captured funds, full or partial, made by
 * BoxOffice (`origin: package`) or learnt of by webhook (`external`).
 *
 * @property int $id
 * @property string $public_id
 * @property string|null $request_key
 * @property Origin $origin
 * @property int $payment_id
 * @property int $amount_minor
 * @property string $currency
 * @property string|null $reason
 * @property RefundStatus $status
 * @property string|null $reference
 * @property string|null $failure_code
 * @property string|null $actor_type
 * @property string|null $actor_id
 * @property array<string, mixed>|null $metadata
 * @property Carbon|null $settled_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PaymentModel $payment
 */
final class RefundModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<RefundFactory> */
    use HasFactory;

    use HasPublicId;

    public const string PUBLIC_ID_PREFIX = PublicId::REFUND;

    protected $fillable = [
        'public_id',
        'request_key',
        'origin',
        'payment_id',
        'amount_minor',
        'currency',
        'reason',
        'status',
        'reference',
        'failure_code',
        'actor_type',
        'actor_id',
        'metadata',
    ];

    public function getTable(): string
    {
        return Tables::name('refunds');
    }

    public function getConnectionName(): ?string
    {
        return $this->connection === null ? Tables::connection() : parent::getConnectionName();
    }

    public function money(): Money
    {
        return Money::of($this->amount_minor, $this->currency);
    }

    /**
     * @return BelongsTo<PaymentModel, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(PaymentModel::class, 'payment_id');
    }

    protected static function newFactory(): RefundFactory
    {
        return RefundFactory::new();
    }

    protected function casts(): array
    {
        return [
            'origin' => Origin::class,
            'payment_id' => 'integer',
            'amount_minor' => 'integer',
            'status' => RefundStatus::class,
            'metadata' => 'array',
            'settled_at' => 'datetime',
        ];
    }
}
