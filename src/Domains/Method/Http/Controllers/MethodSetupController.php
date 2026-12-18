<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Http\Controllers;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Method\Http\Requests\ConfirmMethodSetupRequest;
use RefactorCircus\BoxOffice\Domains\Method\Http\Requests\ShowMethodSetupRequest;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;

final class MethodSetupController
{
    public function show(ShowMethodSetupRequest $request, MethodSetupModel $setup): JsonResponse
    {
        return $request->persist();
    }

    public function confirm(ConfirmMethodSetupRequest $request, MethodSetupModel $setup): JsonResponse
    {
        return $request->persist();
    }
}
