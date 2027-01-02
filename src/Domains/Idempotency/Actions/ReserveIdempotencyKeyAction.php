<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Actions;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Idempotency\Data\ReserveIdempotencyKeyData;
use RefactorCircus\BoxOffice\Domains\Idempotency\Events\IdempotencyKeyReservedActionEvent;
use RefactorCircus\BoxOffice\Domains\Idempotency\Events\IdempotencyKeyReservingActionEvent;
use RefactorCircus\BoxOffice\Domains\Idempotency\Events\IdempotencyKeyReservingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Reserve an idempotency key for a request: insert its row, locked, unless
 * the scope already holds the key. The unique (`scope`, `key`) index decides
 * a race between two identical requests (`insertOrIgnore`), so exactly one
 * of them runs.
 *
 * Returns the row either way; `wasRecentlyCreated` is true only for the
 * request that reserved it. A row is kept until it is pruned, so an expired
 * but unpruned key still answers as held.
 */
final class ReserveIdempotencyKeyAction extends Action
{
    public function __construct(private readonly Repository $config) {}

    protected function handle(ReserveIdempotencyKeyData $data): IdempotencyKeyModel
    {
        IdempotencyKeyReservingActionEvent::dispatch($data);

        try {
            $idempotencyKey = $this->perform($data);
        } catch (Throwable $exception) {
            IdempotencyKeyReservingFailedActionEvent::dispatch($exception, $data);

            throw $exception;
        }

        IdempotencyKeyReservedActionEvent::dispatch($idempotencyKey);

        return $idempotencyKey;
    }

    private function perform(ReserveIdempotencyKeyData $data): IdempotencyKeyModel
    {
        return Tables::db()->transaction(function () use ($data): IdempotencyKeyModel {
            $now = Carbon::now();

            $inserted = IdempotencyKeyModel::query()->insertOrIgnore([
                'scope' => $data->scope,
                'key' => $data->key,
                'fingerprint' => $data->fingerprint,
                'locked_at' => $now,
                'expires_at' => $now->copy()->addHours($this->retentionHours()),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $idempotencyKey = IdempotencyKeyModel::query()
                ->where('scope', $data->scope)
                ->where('key', $data->key)
                ->firstOrFail();

            $idempotencyKey->wasRecentlyCreated = $inserted > 0;

            return $idempotencyKey;
        });
    }

    private function retentionHours(): int
    {
        $hours = $this->config->get('box-office.idempotency.retention_hours', 24);

        return is_numeric($hours) ? max(1, (int) $hours) : 24;
    }
}
