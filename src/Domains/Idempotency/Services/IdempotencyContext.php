<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Services;

use RefactorCircus\BoxOffice\Domains\Idempotency\Support\RequestKey;

/**
 * The idempotency state of the request being handled, bound `scoped` so
 * nothing survives into the next Octane request or queued job.
 *
 * `IdempotencyGuard` fills it when it reserves a key; actions read
 * `requestKey()` for the `request_key` column of what they create, and may
 * `recordResource()` so the stored response names the record. The package's
 * base HTTP request calls `markExecuting()` once it has passed authorization
 * and validation: a refusal before that point leaves nothing done, so the
 * key is released for the client to correct and retry.
 */
final class IdempotencyContext
{
    private ?string $idempotencyKey = null;

    private ?string $requestKey = null;

    private bool $executing = false;

    private ?string $resourceType = null;

    private ?string $resourceId = null;

    /**
     * Start a new idempotent operation, forgetting the last one.
     */
    public function begin(string $idempotencyKey, string $requestKey): void
    {
        $this->reset();
        $this->idempotencyKey = $idempotencyKey;
        $this->requestKey = $requestKey;
    }

    /**
     * Forget everything: no key, not executing, no resource.
     */
    public function reset(): void
    {
        $this->idempotencyKey = null;
        $this->requestKey = null;
        $this->executing = false;
        $this->resourceType = null;
        $this->resourceId = null;
    }

    /**
     * The client's `Idempotency-Key`, or null when none was sent.
     */
    public function idempotencyKey(): ?string
    {
        return $this->idempotencyKey;
    }

    /**
     * The request key for the record this request creates. Without an
     * `Idempotency-Key` (allowed only while `box-office.idempotency.required`
     * is off) it is random, made once per request.
     */
    public function requestKey(): string
    {
        return $this->requestKey ??= RequestKey::random();
    }

    /**
     * Authorization and validation passed: from here on the request may have
     * changed something, so its response is stored whatever it is.
     */
    public function markExecuting(): void
    {
        $this->executing = true;
    }

    /**
     * The request passed its own checks but waits for an approval before
     * its work runs: until `markExecuting()` is called again, a refusal
     * (approval required, a wrong or expired code) releases the key, so the
     * caller can answer the approval and retry with the same key.
     */
    public function awaitApproval(): void
    {
        $this->executing = false;
    }

    public function isExecuting(): bool
    {
        return $this->executing;
    }

    /**
     * Name the record the request created, kept beside its stored response.
     */
    public function recordResource(string $type, string $id): void
    {
        $this->resourceType = $type;
        $this->resourceId = $id;
    }

    /**
     * @return array{type: string, id: string}|null
     */
    public function resource(): ?array
    {
        return $this->resourceType === null || $this->resourceId === null
            ? null
            : ['type' => $this->resourceType, 'id' => $this->resourceId];
    }
}
