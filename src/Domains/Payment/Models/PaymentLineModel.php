<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Database\Factories\PaymentLineFactory;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * One line of what a payment pays for, as its payable priced it: the
 * payable's key (an invoice number, a cart line), a description, quantity
 * and amount in the payment's currency.
 *
 * @property int $id
 * @property int $payment_id
 * @property string $payable_key
 * @property string|null $description
 * @property int $quantity
 * @property int $amount_minor
 * @property string $currency
 * @property array<string, mixed>|null $meta
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PaymentModel $payment
 */
final class PaymentLineModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<PaymentLineFactory> */
    use HasFactory;

    protected $fillable = [
        'payment_id',
        'payable_key',
        'description',
        'quantity',
        'amount_minor',
        'currency',
        'meta',
    ];

    public function getTable(): string
    {
        return Tables::name('payment_lines');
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

    protected static function newFactory(): PaymentLineFactory
    {
        return PaymentLineFactory::new();
    }

    protected function casts(): array
    {
        return [
            'payment_id' => 'integer',
            'quantity' => 'integer',
            'amount_minor' => 'integer',
            'meta' => 'array',
        ];
    }
}
