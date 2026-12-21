<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payable\Http\Controllers;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Payable\Http\Requests\IndexPayablesRequest;

final class PayableController
{
    public function index(IndexPayablesRequest $request): JsonResponse
    {
        return $request->persist();
    }
}
