<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Database\Factories\CaptureFactory;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Origin;
use RefactorCircus\BoxOffice\Support\Concerns\HasPublicId;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Support\PublicId;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * One capture of an authorised payment, full or partial, made by BoxOffice
 * (`origin: package`) or learnt of by webhook (`external`).
 *
 * @property int $id
 * @property string $public_id
 * @property string|null $request_key
 * @property Origin $origin
 * @property int $payment_id
 * @property int $amount_minor
 * @property string $currency
 * @property bool $final
 * @property CaptureStatus $status
 * @property string|null $reference
 * @property string|null $failure_code
 * @property string|null $actor_type
 * @property string|null $actor_id
 * @property Carbon|null $settled_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PaymentModel $payment
 */
final class CaptureModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<CaptureFactory> */
    use HasFactory;

    use HasPublicId;

    public const string PUBLIC_ID_PREFIX = PublicId::CAPTURE;

    protected $fillable = [
        'public_id',
        'request_key',
        'origin',
        'payment_id',
        'amount_minor',
        'currency',
        'final',
        'status',
        'reference',
        'failure_code',
        'actor_type',
        'actor_id',
    ];

    public function getTable(): string
    {
        return Tables::name('captures');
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

    protected static function newFactory(): CaptureFactory
    {
        return CaptureFactory::new();
    }

    protected function casts(): array
    {
        return [
            'origin' => Origin::class,
            'payment_id' => 'integer',
            'amount_minor' => 'integer',
            'final' => 'boolean',
            'status' => CaptureStatus::class,
            'settled_at' => 'datetime',
        ];
    }
}
