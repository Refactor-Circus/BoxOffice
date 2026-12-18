<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Database\Factories\FollowUpFactory;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\Reconciliation;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * One named side effect of a secured payment (a receipt, an ERP push),
 * delivered by a queued job under a lease: its state, attempts, the remote
 * receipt, and what a status lookup last saw.
 *
 * @property int $id
 * @property int $payment_id
 * @property string $name
 * @property FollowUpState $state
 * @property int $attempts
 * @property string|null $attempt_id
 * @property Carbon|null $attempted_at
 * @property Carbon|null $lease_expires_at
 * @property string|null $error_code
 * @property string|null $receipt
 * @property Carbon|null $received_at
 * @property int $status_attempts
 * @property Carbon|null $status_next_at
 * @property Reconciliation|null $reconciliation
 * @property string|null $remote_delivery_state
 * @property string|null $remote_processor_state
 * @property Carbon|null $checked_at
 * @property array<string, string>|null $issue_reported_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PaymentModel $payment
 */
final class FollowUpModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<FollowUpFactory> */
    use HasFactory;

    protected $fillable = [
        'payment_id',
        'name',
        'state',
        'attempts',
        'attempt_id',
        'attempted_at',
        'lease_expires_at',
        'error_code',
        'receipt',
        'received_at',
        'status_attempts',
        'status_next_at',
        'reconciliation',
        'remote_delivery_state',
        'remote_processor_state',
        'checked_at',
        'issue_reported_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'attempts' => 0,
        'status_attempts' => 0,
    ];

    public function getTable(): string
    {
        return Tables::name('follow_ups');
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

    protected static function newFactory(): FollowUpFactory
    {
        return FollowUpFactory::new();
    }

    protected function casts(): array
    {
        return [
            'payment_id' => 'integer',
            'state' => FollowUpState::class,
            'attempts' => 'integer',
            'attempted_at' => 'datetime',
            'lease_expires_at' => 'datetime',
            'received_at' => 'datetime',
            'status_attempts' => 'integer',
            'status_next_at' => 'datetime',
            'reconciliation' => Reconciliation::class,
            'checked_at' => 'datetime',
            'issue_reported_at' => 'array',
        ];
    }
}
