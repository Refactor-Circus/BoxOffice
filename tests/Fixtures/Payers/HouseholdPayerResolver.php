<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Fixtures\Payers;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use LogicException;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\PayerResolver;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;

/**
 * A host resolver: every signed-in actor pays from one shared household
 * account, `$household`.
 */
final class HouseholdPayerResolver implements PayerResolver
{
    public static ?Model $household = null;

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
        return Payer::of(self::$household ?? throw new LogicException('No household set.'));
    }
}
