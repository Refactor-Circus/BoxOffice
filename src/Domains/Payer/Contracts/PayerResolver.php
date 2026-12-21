<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payer\Contracts;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;

/**
 * Who pays for a request, or for what a signed-in actor does: by default
 * the actor themselves; a host whose payers are organizations answers with
 * the actor's organization. Bind your own in
 * `box-office.resolvers.payer`. Bound scoped, so it may read the request.
 */
interface PayerResolver
{
    /**
     * @throws AuthenticationException when nobody is signed in
     */
    public function forRequest(Request $request): Payer;

    public function forActor(Authenticatable $actor): Payer;
}
