<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Database\Factories\ConsentFactory;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Exceptions\ImmutableRecordException;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * One entry of the stored-credential consent ledger: what the payer agreed
 * to (or withdrew), when, where, and under which notice.
 *
 * Append-only: updating or deleting a consent throws
 * `ImmutableRecordException`; a change of mind is a new row. It has
 * `created_at` only. The guard is on the model: a query-builder update
 * bypasses it, so the package never issues one.
 *
 * @property int $id
 * @property string $payer_type
 * @property string $payer_id
 * @property int|null $payment_id
 * @property int|null $method_setup_id
 * @property Agreement $agreement
 * @property bool $granted
 * @property string|null $notice_version
 * @property string|null $notice_text
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string $source
 * @property string|null $token_hash
 * @property string|null $reference
 * @property Carbon|null $created_at
 * @property-read PaymentModel|null $payment
 * @property-read MethodSetupModel|null $methodSetup
 */
final class ConsentModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<ConsentFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'payer_type',
        'payer_id',
        'payment_id',
        'method_setup_id',
        'agreement',
        'granted',
        'notice_version',
        'notice_text',
        'ip_address',
        'user_agent',
        'source',
        'token_hash',
        'reference',
    ];

    public function getTable(): string
    {
        return Tables::name('consents');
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

    /**
     * @return BelongsTo<MethodSetupModel, $this>
     */
    public function methodSetup(): BelongsTo
    {
        return $this->belongsTo(MethodSetupModel::class, 'method_setup_id');
    }

    protected static function booted(): void
    {
        self::updating(static fn (self $consent): never => throw ImmutableRecordException::forModel($consent));
        self::deleting(static fn (self $consent): never => throw ImmutableRecordException::forModel($consent));
    }

    protected static function newFactory(): ConsentFactory
    {
        return ConsentFactory::new();
    }

    protected function casts(): array
    {
        return [
            'payment_id' => 'integer',
            'method_setup_id' => 'integer',
            'agreement' => Agreement::class,
            'granted' => 'boolean',
        ];
    }
}
