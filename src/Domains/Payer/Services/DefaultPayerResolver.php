<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payer\Services;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\PayerResolver;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;

/**
 * The payer is the signed-in user, under its alias from `box-office.payers`
 * (default `user`).
 */
final class DefaultPayerResolver implements PayerResolver
{
    public function forRequest(Request $request): Payer
    {
        $user = $request->user();

        if (! $user instanceof Authenticatable) {
            throw new AuthenticationException;
        }

        return $this->forActor($user);
    }

    public function forActor(Authenticatable $actor): Payer
    {
        if ($actor instanceof Model) {
            return Payer::of($actor);
        }

        $id = $actor->getAuthIdentifier();

        return new Payer($actor::class, is_scalar($id) ? (string) $id : '');
    }
}
