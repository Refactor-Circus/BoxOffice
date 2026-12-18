<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Http\Controllers;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Recovery\Http\Requests\IndexRecoveriesRequest;

final class RecoveryController
{
    public function index(IndexRecoveriesRequest $request): JsonResponse
    {
        return $request->persist();
    }
}
