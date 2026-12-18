<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Http\Requests;

use Illuminate\Http\Response;
use RefactorCircus\BoxOffice\Domains\Method\Actions\DeleteMethodAction;

/**
 * `DELETE methods/{method}`: remove a stored method, disabling its token at
 * the gateway. Answers `204`, `422` when the removal guard refuses, or
 * `503 gateway_unavailable` when the token could not be disabled (the
 * method stays).
 */
final class DestroyMethodRequest extends MethodRouteRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('delete', $this->storedMethod());
    }

    public function persist(): Response
    {
        app(DeleteMethodAction::class)->execute($this->storedMethod());

        return response()->noContent();
    }
}
