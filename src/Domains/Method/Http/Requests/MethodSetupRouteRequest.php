<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Http\Requests;

use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Http\Requests\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A request about one method setup, bound from `{setup}` by its public id.
 */
abstract class MethodSetupRouteRequest extends Request
{
    protected function setup(): MethodSetupModel
    {
        $setup = $this->route('setup');

        return $setup instanceof MethodSetupModel ? $setup : throw new NotFoundHttpException;
    }
}
