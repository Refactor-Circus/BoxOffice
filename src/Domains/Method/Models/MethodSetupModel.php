<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Database\Factories\MethodSetupFactory;
use RefactorCircus\BoxOffice\Domains\Method\Enums\SetupStatus;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Support\Concerns\HasPublicId;
use RefactorCircus\BoxOffice\Support\Encryption\EncryptedArray;
use RefactorCircus\BoxOffice\Support\PublicId;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * Saving a payment method without a payment: a zero-amount authorisation or
 * a gateway setup intent, which may need the payer (3-D Secure) before the
 * method is saved. `encrypted_context` keeps what the method and its
 * consent need once the gateway answers (agreement, label, billing address,
 * consent notice, IP address, user agent), encrypted.
 *
 * @property int $id
 * @property string $public_id
 * @property string|null $request_key
 * @property int $customer_id
 * @property string $payer_type
 * @property string $payer_id
 * @property string $gateway
 * @property string $merchant_account
 * @property string $environment
 * @property string $type
 * @property SetupStatus $status
 * @property string|null $reference
 * @property array<string, mixed>|null $next_action
 * @property array<string, mixed>|null $encrypted_context
 * @property int|null $method_id
 * @property string|null $failure_code
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read CustomerModel $customer
 * @property-read MethodModel|null $method
 */
final class MethodSetupModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<MethodSetupFactory> */
    use HasFactory;

    use HasPublicId;

    public const string PUBLIC_ID_PREFIX = PublicId::METHOD_SETUP;

    protected $fillable = [
        'public_id',
        'request_key',
        'customer_id',
        'payer_type',
        'payer_id',
        'gateway',
        'merchant_account',
        'environment',
        'type',
        'status',
        'reference',
        'next_action',
        'encrypted_context',
        'method_id',
        'failure_code',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['next_action', 'encrypted_context'];

    public function getTable(): string
    {
        return Tables::name('method_setups');
    }

    public function getConnectionName(): ?string
    {
        return $this->connection === null ? Tables::connection() : parent::getConnectionName();
    }

    /**
     * @return BelongsTo<CustomerModel, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(CustomerModel::class, 'customer_id');
    }

    /**
     * @return BelongsTo<MethodModel, $this>
     */
    public function method(): BelongsTo
    {
        return $this->belongsTo(MethodModel::class, 'method_id')->withTrashed();
    }

    protected static function newFactory(): MethodSetupFactory
    {
        return MethodSetupFactory::new();
    }

    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'method_id' => 'integer',
            'status' => SetupStatus::class,
            'next_action' => EncryptedArray::class,
            'encrypted_context' => EncryptedArray::class,
        ];
    }
}
