<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Services;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Idempotency\Actions\CompleteIdempotencyKeyAction;
use RefactorCircus\BoxOffice\Domains\Idempotency\Actions\ReleaseIdempotencyKeyAction;
use RefactorCircus\BoxOffice\Domains\Idempotency\Actions\ReserveIdempotencyKeyAction;
use RefactorCircus\BoxOffice\Domains\Idempotency\Data\CompleteIdempotencyKeyData;
use RefactorCircus\BoxOffice\Domains\Idempotency\Data\ReserveIdempotencyKeyData;
use RefactorCircus\BoxOffice\Domains\Idempotency\Exceptions\IdempotencyInProgressException;
use RefactorCircus\BoxOffice\Domains\Idempotency\Exceptions\IdempotencyKeyReusedException;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\IdempotentResponse;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\RequestKey;
use Throwable;

/**
 * Runs an operation at most once per (actor, route, idempotency key): the
 * core the HTTP middleware and the MCP write tools share.
 *
 *     $response = app(IdempotencyGuard::class)->run($actorKey, 'box-office.payments.store', $key, $fingerprint,
 *         fn (): IdempotentResponse => new IdempotentResponse(201, ['Content-Type' => 'application/json'], $json));
 *
 * - The first call reserves the key (a locked row), fills
 *   `IdempotencyContext`, runs the operation and stores its response, or
 *   releases the key when the operation was refused before it ran.
 * - A repeat with the same fingerprint gets the stored response back with
 *   `replayed` set, and the operation does not run.
 * - A repeat with another fingerprint throws `IdempotencyKeyReusedException`
 *   (422); a repeat while the first holds the lock throws
 *   `IdempotencyInProgressException` (409), abandoned locks included.
 *
 * "Refused before it ran" is any 401 or 403, or a 4xx while
 * `IdempotencyContext::isExecuting()` is still false (authorization and
 * validation had not passed yet). Any other response is stored, so a domain
 * refusal raised by the action replays rather than running twice. An
 * exception thrown out of the operation releases the key only when it was
 * thrown before execution began or is an authorization failure; otherwise
 * the lock stays, because the work may have reached the gateway.
 */
final readonly class IdempotencyGuard
{
    public function __construct(
        private IdempotencyContext $context,
        private ReserveIdempotencyKeyAction $reserve,
        private CompleteIdempotencyKeyAction $complete,
        private ReleaseIdempotencyKeyAction $release,
        private Repository $config,
    ) {}

    /**
     * @param  Closure(): IdempotentResponse  $operation
     *
     * @throws IdempotencyKeyReusedException
     * @throws IdempotencyInProgressException
     */
    public function run(string $actorKey, string $routeName, string $idempotencyKey, string $fingerprint, Closure $operation): IdempotentResponse
    {
        $this->context->begin($idempotencyKey, RequestKey::for($actorKey, $routeName, $idempotencyKey));

        $record = $this->reserve->execute(new ReserveIdempotencyKeyData(
            scope: RequestKey::scope($actorKey, $routeName),
            key: $idempotencyKey,
            fingerprint: $fingerprint,
        ));

        if (! $record->wasRecentlyCreated) {
            return $this->replay($record, $fingerprint);
        }

        try {
            $response = $operation();
        } catch (Throwable $exception) {
            if (! $this->context->isExecuting() || $exception instanceof AuthorizationException || $exception instanceof AuthenticationException) {
                $this->release->execute($record);
            }

            throw $exception;
        }

        if ($this->refusedBeforeRunning($response->status)) {
            $this->release->execute($record);

            return $response;
        }

        $resource = $this->context->resource();

        $this->complete->execute($record, new CompleteIdempotencyKeyData(
            status: $response->status,
            headers: $response->headers,
            body: $response->body,
            resourceType: $resource['type'] ?? null,
            resourceId: $resource['id'] ?? null,
        ));

        return $response;
    }

    private function refusedBeforeRunning(int $status): bool
    {
        return in_array($status, [401, 403], true)
            || (! $this->context->isExecuting() && $status >= 400 && $status < 500);
    }

    private function replay(IdempotencyKeyModel $record, string $fingerprint): IdempotentResponse
    {
        if (! hash_equals($record->fingerprint, $fingerprint)) {
            throw IdempotencyKeyReusedException::make();
        }

        if ($record->response_status === null) {
            throw $this->isAbandoned($record) ? IdempotencyInProgressException::abandoned() : IdempotencyInProgressException::running();
        }

        return new IdempotentResponse(
            status: $record->response_status,
            headers: array_filter($record->response_headers ?? [], is_string(...)),
            body: $record->response_body ?? '',
            replayed: true,
        );
    }

    private function isAbandoned(IdempotencyKeyModel $record): bool
    {
        $seconds = $this->config->get('box-office.idempotency.lock_seconds', 60);
        $seconds = is_numeric($seconds) ? (int) $seconds : 60;

        return $record->locked_at === null || $record->locked_at->lte(Carbon::now()->subSeconds($seconds));
    }
}
