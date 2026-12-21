<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Http\Controllers;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Payment\Http\Requests\IndexDisputesRequest;

final class DisputeController
{
    public function index(IndexDisputesRequest $request): JsonResponse
    {
        return $request->persist();
    }
}
