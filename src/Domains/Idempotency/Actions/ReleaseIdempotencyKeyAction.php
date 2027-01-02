<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Actions;

use RefactorCircus\BoxOffice\Domains\Idempotency\Events\IdempotencyKeyReleasedActionEvent;
use RefactorCircus\BoxOffice\Domains\Idempotency\Events\IdempotencyKeyReleasingActionEvent;
use RefactorCircus\BoxOffice\Domains\Idempotency\Events\IdempotencyKeyReleasingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Release an idempotency key whose request was refused before it ran (it
 * failed authorization or validation): the row is deleted, so the client
 * may correct the request and send it again with the same key.
 */
final class ReleaseIdempotencyKeyAction extends Action
{
    protected function handle(IdempotencyKeyModel $idempotencyKey): void
    {
        IdempotencyKeyReleasingActionEvent::dispatch($idempotencyKey);

        try {
            $this->perform($idempotencyKey);
        } catch (Throwable $exception) {
            IdempotencyKeyReleasingFailedActionEvent::dispatch($exception, $idempotencyKey);

            throw $exception;
        }

        IdempotencyKeyReleasedActionEvent::dispatch($idempotencyKey);
    }

    private function perform(IdempotencyKeyModel $idempotencyKey): void
    {
        Tables::db()->transaction(fn (): ?bool => $idempotencyKey->delete());
    }
}
