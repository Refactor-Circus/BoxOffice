<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Database\Factories\MethodFactory;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Support\Concerns\HasPublicId;
use RefactorCircus\BoxOffice\Support\Encryption\Encrypted;
use RefactorCircus\BoxOffice\Support\Encryption\EncryptedArray;
use RefactorCircus\BoxOffice\Support\PublicId;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * A stored payment method: the gateway's token (encrypted, found through its
 * blind index `token_hash`), and what may be shown of it in clear: brand,
 * last four, expiry. Usable only in the gateway scope it was saved in.
 *
 * `type` is a string: `card`, `bank_account` (see `MethodType`) or a
 * driver's own type.
 *
 * @property int $id
 * @property string $public_id
 * @property int $customer_id
 * @property string $payer_type
 * @property string $payer_id
 * @property string $gateway
 * @property string $merchant_account
 * @property string $environment
 * @property string $type
 * @property string|null $brand
 * @property string|null $last4
 * @property int|null $exp_month
 * @property int|null $exp_year
 * @property string|null $funding
 * @property string|null $issuer_country
 * @property string|null $bank_name
 * @property string|null $account_type
 * @property string|null $fingerprint
 * @property bool $network_token
 * @property Agreement|null $agreement
 * @property string $token
 * @property string $token_hash
 * @property string|null $network_transaction_reference
 * @property array<string, mixed>|null $billing_address
 * @property string|null $label
 * @property Carbon|null $disabled_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read CustomerModel $customer
 */
final class MethodModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<MethodFactory> */
    use HasFactory;

    use HasPublicId;
    use SoftDeletes;

    public const string PUBLIC_ID_PREFIX = PublicId::METHOD;

    protected $fillable = [
        'public_id',
        'customer_id',
        'payer_type',
        'payer_id',
        'gateway',
        'merchant_account',
        'environment',
        'type',
        'brand',
        'last4',
        'exp_month',
        'exp_year',
        'funding',
        'issuer_country',
        'bank_name',
        'account_type',
        'fingerprint',
        'network_token',
        'agreement',
        'token',
        'token_hash',
        'network_transaction_reference',
        'billing_address',
        'label',
        'disabled_at',
    ];

    /**
     * Secrets never leave the model by serialization.
     *
     * @var list<string>
     */
    protected $hidden = ['token', 'token_hash', 'network_transaction_reference', 'billing_address'];

    public function getTable(): string
    {
        return Tables::name('methods');
    }

    public function getConnectionName(): ?string
    {
        return $this->connection === null ? Tables::connection() : parent::getConnectionName();
    }

    /**
     * Whether the gateway disabled the token (or BoxOffice did on delete).
     */
    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    /**
     * @return BelongsTo<CustomerModel, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(CustomerModel::class, 'customer_id');
    }

    protected static function newFactory(): MethodFactory
    {
        return MethodFactory::new();
    }

    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'exp_month' => 'integer',
            'exp_year' => 'integer',
            'network_token' => 'boolean',
            'agreement' => Agreement::class,
            'token' => Encrypted::class,
            'network_transaction_reference' => Encrypted::class,
            'billing_address' => EncryptedArray::class,
            'disabled_at' => 'datetime',
        ];
    }
}
