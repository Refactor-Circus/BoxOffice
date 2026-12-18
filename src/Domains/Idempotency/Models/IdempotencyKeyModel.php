<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Database\Factories\IdempotencyKeyFactory;
use RefactorCircus\BoxOffice\Support\Encryption\Encrypted;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * One `Idempotency-Key` a caller sent to one route: the request's
 * fingerprint, the lock while it runs, and the response to replay once it is
 * done (body encrypted). `scope` is a hash of the actor and the route.
 *
 * @property int $id
 * @property string $scope
 * @property string $key
 * @property string $fingerprint
 * @property Carbon|null $locked_at
 * @property int|null $response_status
 * @property array<string, string|list<string>>|null $response_headers
 * @property string|null $response_body
 * @property string|null $resource_type
 * @property string|null $resource_id
 * @property Carbon $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class IdempotencyKeyModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<IdempotencyKeyFactory> */
    use HasFactory;

    protected $fillable = [
        'scope',
        'key',
        'fingerprint',
        'locked_at',
        'response_status',
        'response_headers',
        'response_body',
        'resource_type',
        'resource_id',
        'expires_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['response_body'];

    public function getTable(): string
    {
        return Tables::name('idempotency_keys');
    }

    public function getConnectionName(): ?string
    {
        return $this->connection === null ? Tables::connection() : parent::getConnectionName();
    }

    protected static function newFactory(): IdempotencyKeyFactory
    {
        return IdempotencyKeyFactory::new();
    }

    protected function casts(): array
    {
        return [
            'locked_at' => 'datetime',
            'response_status' => 'integer',
            'response_headers' => 'array',
            'response_body' => Encrypted::class,
            'expires_at' => 'datetime',
        ];
    }
}
