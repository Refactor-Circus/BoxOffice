<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Database\Factories\GatewayEventFactory;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventStatus;
use RefactorCircus\BoxOffice\Support\Concerns\HasPublicId;
use RefactorCircus\BoxOffice\Support\Encryption\Encrypted;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Support\PublicId;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * One verified gateway notification in the webhook inbox: what it is about,
 * the references it names, its amount, and the raw notification (encrypted,
 * cleared after the retention period). `dedupe_key` is unique per gateway,
 * so a redelivery is stored once.
 *
 * @property int $id
 * @property string $public_id
 * @property string $gateway
 * @property string $merchant_account
 * @property string $environment
 * @property EventCategory $category
 * @property string $type
 * @property string $dedupe_key
 * @property string|null $reference
 * @property string|null $original_reference
 * @property string|null $merchant_reference
 * @property bool|null $success
 * @property int|null $amount_minor
 * @property string|null $currency
 * @property Carbon|null $occurred_at
 * @property string|null $payload
 * @property EventStatus $status
 * @property string|null $error_code
 * @property int $attempts
 * @property Carbon|null $processed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class GatewayEventModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<GatewayEventFactory> */
    use HasFactory;

    use HasPublicId;

    public const string PUBLIC_ID_PREFIX = PublicId::GATEWAY_EVENT;

    protected $fillable = [
        'public_id',
        'gateway',
        'merchant_account',
        'environment',
        'category',
        'type',
        'dedupe_key',
        'reference',
        'original_reference',
        'merchant_reference',
        'success',
        'amount_minor',
        'currency',
        'occurred_at',
        'payload',
        'status',
        'error_code',
        'attempts',
        'processed_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'attempts' => 0,
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['payload'];

    public function getTable(): string
    {
        return Tables::name('gateway_events');
    }

    public function getConnectionName(): ?string
    {
        return $this->connection === null ? Tables::connection() : parent::getConnectionName();
    }

    /**
     * The notification's amount, when it carries one.
     */
    public function money(): ?Money
    {
        return $this->amount_minor === null || $this->currency === null ? null : Money::of($this->amount_minor, $this->currency);
    }

    protected static function newFactory(): GatewayEventFactory
    {
        return GatewayEventFactory::new();
    }

    protected function casts(): array
    {
        return [
            'category' => EventCategory::class,
            'success' => 'boolean',
            'amount_minor' => 'integer',
            'occurred_at' => 'datetime',
            'payload' => Encrypted::class,
            'status' => EventStatus::class,
            'attempts' => 'integer',
            'processed_at' => 'datetime',
        ];
    }
}
