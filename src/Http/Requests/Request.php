<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Http\Requests;

use RefactorCircus\BoxOffice\Domains\Idempotency\Services\IdempotencyContext;
use RefactorCircus\BoxOffice\Support\Authorization\BoxOfficeAbilities;
use RefactorCircus\Keystone\Http\Requests\Request as KeystoneRequest;

/**
 * Base of BoxOffice's HTTP requests: Keystone's, with the checks every domain
 * shares. Each request validates, authorizes, and carries out its action in
 * `persist()`, so controllers only `return $request->persist();`.
 */
abstract class Request extends KeystoneRequest
{
    /**
     * Whether the caller holds the ability configured under
     * `box-office.abilities.{key}`; everyone does while authorization is
     * off.
     */
    protected function holds(string $key): bool
    {
        return $this->authorizer()->allows($this->user(), BoxOfficeAbilities::name($key));
    }

    /**
     * Authorize and validate, then mark the request as executing: from here
     * on it may change something, so an idempotent route stores whatever it
     * answers. A refusal before this point (401, 403, 422) releases the
     * `Idempotency-Key` for the client to correct and retry.
     */
    public function validateResolved(): void
    {
        parent::validateResolved();

        $this->container->make(IdempotencyContext::class)->markExecuting();
    }
}
