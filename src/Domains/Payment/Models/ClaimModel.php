<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Database\Factories\ClaimFactory;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * A payment's hold on one payable key, unique per (payable type, claim
 * scope, key), so the same thing cannot be paid for twice at once. A claim
 * is released (deleted) when its payment fails or is cancelled.
 *
 * @property int $id
 * @property int $payment_id
 * @property string $payable_type
 * @property string $claim_scope
 * @property string $payable_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PaymentModel $payment
 */
final class ClaimModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<ClaimFactory> */
    use HasFactory;

    protected $fillable = [
        'payment_id',
        'payable_type',
        'claim_scope',
        'payable_key',
    ];

    public function getTable(): string
    {
        return Tables::name('claims');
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

    protected static function newFactory(): ClaimFactory
    {
        return ClaimFactory::new();
    }

    protected function casts(): array
    {
        return [
            'payment_id' => 'integer',
        ];
    }
}
