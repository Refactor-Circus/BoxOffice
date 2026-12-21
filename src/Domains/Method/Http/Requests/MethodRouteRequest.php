<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Http\Requests;

use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Http\Requests\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A request about one stored method, bound from `{method}` by its public
 * id. The route binds removed methods too (so an idempotent replay finds
 * its route); the request treats them as not found.
 */
abstract class MethodRouteRequest extends Request
{
    protected function storedMethod(): MethodModel
    {
        $method = $this->route('method');

        return $method instanceof MethodModel && ! $method->trashed() ? $method : throw new NotFoundHttpException;
    }
}
