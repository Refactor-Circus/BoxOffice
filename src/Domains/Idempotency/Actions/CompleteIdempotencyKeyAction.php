<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Actions;

use RefactorCircus\BoxOffice\Domains\Idempotency\Data\CompleteIdempotencyKeyData;
use RefactorCircus\BoxOffice\Domains\Idempotency\Events\IdempotencyKeyCompletedActionEvent;
use RefactorCircus\BoxOffice\Domains\Idempotency\Events\IdempotencyKeyCompletingActionEvent;
use RefactorCircus\BoxOffice\Domains\Idempotency\Events\IdempotencyKeyCompletingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Store a finished request's response under its idempotency key and lift
 * the lock, so a retry replays it. The body is encrypted at rest.
 */
final class CompleteIdempotencyKeyAction extends Action
{
    protected function handle(IdempotencyKeyModel $idempotencyKey, CompleteIdempotencyKeyData $data): IdempotencyKeyModel
    {
        IdempotencyKeyCompletingActionEvent::dispatch($idempotencyKey, $data);

        try {
            $this->perform($idempotencyKey, $data);
        } catch (Throwable $exception) {
            IdempotencyKeyCompletingFailedActionEvent::dispatch($exception, $idempotencyKey, $data);

            throw $exception;
        }

        IdempotencyKeyCompletedActionEvent::dispatch($idempotencyKey);

        return $idempotencyKey;
    }

    private function perform(IdempotencyKeyModel $idempotencyKey, CompleteIdempotencyKeyData $data): void
    {
        Tables::db()->transaction(fn (): bool => $idempotencyKey->forceFill([
            'locked_at' => null,
            'response_status' => $data->status,
            'response_headers' => $data->headers,
            'response_body' => $data->body,
            'resource_type' => $data->resourceType,
            'resource_id' => $data->resourceId,
        ])->save());
    }
}
