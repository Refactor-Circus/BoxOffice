<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Database\Factories\PaymentFactory;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureMethod;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Initiator;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\SetupFutureUsage;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\StoredCredentialUsage;
use RefactorCircus\BoxOffice\Support\Concerns\HasPublicId;
use RefactorCircus\BoxOffice\Support\Currency;
use RefactorCircus\BoxOffice\Support\Encryption\EncryptedArray;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Support\PublicId;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * A payment: an intent to take an amount for a payable, its authorisation
 * status, and the running totals of what was captured, refunded and
 * disputed, all in the payment's currency's minor units.
 *
 * `merchant_reference` is what the gateway sees as its reference and what
 * webhooks are matched on; it defaults to the public id. Only
 * `RecordPaymentResultAction` writes `status`.
 *
 * @property int $id
 * @property string $public_id
 * @property string $merchant_reference
 * @property string|null $request_key
 * @property string $payer_type
 * @property string $payer_id
 * @property string|null $actor_type
 * @property string|null $actor_id
 * @property int|null $customer_id
 * @property string $payable_type
 * @property string $claim_scope
 * @property string $gateway
 * @property string $merchant_account
 * @property string $environment
 * @property int|null $method_id
 * @property string|null $method_type
 * @property array<string, mixed>|null $method_summary
 * @property CaptureMethod $capture_method
 * @property SetupFutureUsage $setup_future_usage
 * @property Initiator $initiator
 * @property StoredCredentialUsage $stored_credential_usage
 * @property Agreement|null $agreement
 * @property string $currency
 * @property int $amount_minor
 * @property int $amount_capturable_minor
 * @property int $amount_captured_minor
 * @property int $amount_refunded_minor
 * @property int $amount_disputed_minor
 * @property PaymentStatus $status
 * @property string|null $reference
 * @property string|null $failure_code
 * @property string|null $failure_message
 * @property array<string, mixed>|null $next_action
 * @property array<string, mixed>|null $encrypted_context
 * @property Carbon|null $succeeded_at
 * @property Carbon|null $canceled_at
 * @property Carbon|null $failed_at
 * @property string|null $cancellation_reason
 * @property array<string, mixed>|null $metadata
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read CustomerModel|null $customer
 * @property-read MethodModel|null $method
 * @property-read Collection<int, PaymentLineModel> $lines
 * @property-read Collection<int, ClaimModel> $claims
 * @property-read Collection<int, CaptureModel> $captures
 * @property-read Collection<int, RefundModel> $refunds
 * @property-read Collection<int, DisputeModel> $disputes
 * @property-read Collection<int, FollowUpModel> $followUps
 */
final class PaymentModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    use HasPublicId;

    public const string PUBLIC_ID_PREFIX = PublicId::PAYMENT;

    protected $fillable = [
        'public_id',
        'merchant_reference',
        'request_key',
        'payer_type',
        'payer_id',
        'actor_type',
        'actor_id',
        'customer_id',
        'payable_type',
        'claim_scope',
        'gateway',
        'merchant_account',
        'environment',
        'method_id',
        'method_type',
        'method_summary',
        'capture_method',
        'setup_future_usage',
        'initiator',
        'stored_credential_usage',
        'agreement',
        'currency',
        'amount_minor',
        'amount_capturable_minor',
        'amount_captured_minor',
        'amount_refunded_minor',
        'amount_disputed_minor',
        'status',
        'reference',
        'failure_code',
        'failure_message',
        'next_action',
        'encrypted_context',
        'succeeded_at',
        'canceled_at',
        'failed_at',
        'cancellation_reason',
        'metadata',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'amount_capturable_minor' => 0,
        'amount_captured_minor' => 0,
        'amount_refunded_minor' => 0,
        'amount_disputed_minor' => 0,
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['next_action', 'encrypted_context'];

    public function getTable(): string
    {
        return Tables::name('payments');
    }

    public function getConnectionName(): ?string
    {
        return $this->connection === null ? Tables::connection() : parent::getConnectionName();
    }

    /**
     * One of the payment's amount columns as Money in its currency:
     * `amount_minor` by default, or `amount_captured_minor`, ...
     */
    public function money(string $column = 'amount_minor'): Money
    {
        $minor = $this->getAttribute($column);

        return Money::of(is_int($minor) ? $minor : (int) $minor, $this->currency());
    }

    /**
     * The payment's currency.
     */
    public function currency(): Currency
    {
        return Currency::of($this->currency);
    }

    /**
     * @return BelongsTo<CustomerModel, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(CustomerModel::class, 'customer_id');
    }

    /**
     * The stored method charged, deleted or not.
     *
     * @return BelongsTo<MethodModel, $this>
     */
    public function method(): BelongsTo
    {
        return $this->belongsTo(MethodModel::class, 'method_id')->withTrashed();
    }

    /**
     * @return HasMany<PaymentLineModel, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PaymentLineModel::class, 'payment_id');
    }

    /**
     * @return HasMany<ClaimModel, $this>
     */
    public function claims(): HasMany
    {
        return $this->hasMany(ClaimModel::class, 'payment_id');
    }

    /**
     * @return HasMany<CaptureModel, $this>
     */
    public function captures(): HasMany
    {
        return $this->hasMany(CaptureModel::class, 'payment_id');
    }

    /**
     * @return HasMany<RefundModel, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(RefundModel::class, 'payment_id');
    }

    /**
     * @return HasMany<DisputeModel, $this>
     */
    public function disputes(): HasMany
    {
        return $this->hasMany(DisputeModel::class, 'payment_id');
    }

    /**
     * @return HasMany<FollowUpModel, $this>
     */
    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUpModel::class, 'payment_id');
    }

    /**
     * The merchant reference defaults to the public id, once that is set.
     */
    protected static function booted(): void
    {
        self::creating(static function (self $payment): void {
            if (! is_string($payment->getAttribute('merchant_reference')) || $payment->getAttribute('merchant_reference') === '') {
                $payment->setAttribute('merchant_reference', $payment->public_id);
            }
        });
    }

    protected static function newFactory(): PaymentFactory
    {
        return PaymentFactory::new();
    }

    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'method_id' => 'integer',
            'method_summary' => 'array',
            'capture_method' => CaptureMethod::class,
            'setup_future_usage' => SetupFutureUsage::class,
            'initiator' => Initiator::class,
            'stored_credential_usage' => StoredCredentialUsage::class,
            'agreement' => Agreement::class,
            'amount_minor' => 'integer',
            'amount_capturable_minor' => 'integer',
            'amount_captured_minor' => 'integer',
            'amount_refunded_minor' => 'integer',
            'amount_disputed_minor' => 'integer',
            'status' => PaymentStatus::class,
            'next_action' => EncryptedArray::class,
            'encrypted_context' => EncryptedArray::class,
            'succeeded_at' => 'datetime',
            'canceled_at' => 'datetime',
            'failed_at' => 'datetime',
            'metadata' => 'array',
        ];
    }
}
