<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Database\Factories\DisputeFactory;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Support\Concerns\HasPublicId;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Support\PublicId;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * A dispute (chargeback) on a payment, kept up to date from the gateway's
 * notifications. Defending it stays in the gateway's dashboard.
 *
 * @property int $id
 * @property string $public_id
 * @property int $payment_id
 * @property string $gateway_reference
 * @property int $amount_minor
 * @property string $currency
 * @property string|null $reason
 * @property DisputeStatus $status
 * @property Carbon|null $evidence_due_by
 * @property Carbon|null $opened_at
 * @property Carbon|null $closed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PaymentModel $payment
 */
final class DisputeModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<DisputeFactory> */
    use HasFactory;

    use HasPublicId;

    public const string PUBLIC_ID_PREFIX = PublicId::DISPUTE;

    protected $fillable = [
        'public_id',
        'payment_id',
        'gateway_reference',
        'amount_minor',
        'currency',
        'reason',
        'status',
        'evidence_due_by',
        'opened_at',
        'closed_at',
    ];

    public function getTable(): string
    {
        return Tables::name('disputes');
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

    protected static function newFactory(): DisputeFactory
    {
        return DisputeFactory::new();
    }

    protected function casts(): array
    {
        return [
            'payment_id' => 'integer',
            'amount_minor' => 'integer',
            'status' => DisputeStatus::class,
            'evidence_due_by' => 'datetime',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }
}
