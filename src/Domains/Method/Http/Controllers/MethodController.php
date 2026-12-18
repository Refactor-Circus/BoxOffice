<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use RefactorCircus\BoxOffice\Domains\Method\Http\Requests\DestroyMethodRequest;
use RefactorCircus\BoxOffice\Domains\Method\Http\Requests\IndexMethodsRequest;
use RefactorCircus\BoxOffice\Domains\Method\Http\Requests\StoreMethodRequest;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;

final class MethodController
{
    public function index(IndexMethodsRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function store(StoreMethodRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function destroy(DestroyMethodRequest $request, MethodModel $method): Response
    {
        return $request->persist();
    }
}
