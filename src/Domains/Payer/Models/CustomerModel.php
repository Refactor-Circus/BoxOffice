<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payer\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Database\Factories\CustomerFactory;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Concerns\HasPublicId;
use RefactorCircus\BoxOffice\Support\PublicId;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * How a payer is known in one gateway scope (gateway, merchant account,
 * environment): the gateway's customer id, or the opaque shopper reference
 * BoxOffice chose for it. Never personal data.
 *
 * @property int $id
 * @property string $public_id
 * @property string $payer_type
 * @property string $payer_id
 * @property string $gateway
 * @property string $merchant_account
 * @property string $environment
 * @property string $reference
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, MethodModel> $methods
 * @property-read Collection<int, PaymentModel> $payments
 */
final class CustomerModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    use HasPublicId;

    public const string PUBLIC_ID_PREFIX = PublicId::CUSTOMER;

    protected $fillable = [
        'public_id',
        'payer_type',
        'payer_id',
        'gateway',
        'merchant_account',
        'environment',
        'reference',
    ];

    public function getTable(): string
    {
        return Tables::name('customers');
    }

    public function getConnectionName(): ?string
    {
        return $this->connection === null ? Tables::connection() : parent::getConnectionName();
    }

    /**
     * @return HasMany<MethodModel, $this>
     */
    public function methods(): HasMany
    {
        return $this->hasMany(MethodModel::class, 'customer_id');
    }

    /**
     * @return HasMany<PaymentModel, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(PaymentModel::class, 'customer_id');
    }

    protected static function newFactory(): CustomerFactory
    {
        return CustomerFactory::new();
    }
}
