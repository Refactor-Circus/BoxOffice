<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Method\Actions\ShowMethodSetupAction;
use RefactorCircus\BoxOffice\Domains\Method\Resources\MethodSetupResource;

/**
 * `GET method-setups/{setup}`: where a setup is, with its method once
 * saved.
 */
final class ShowMethodSetupRequest extends MethodSetupRouteRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('view', $this->setup());
    }

    public function persist(): JsonResponse
    {
        return new MethodSetupResource(app(ShowMethodSetupAction::class)->execute($this->setup()))->response();
    }
}
