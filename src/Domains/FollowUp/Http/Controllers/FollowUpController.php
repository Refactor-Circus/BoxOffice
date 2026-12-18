<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Http\Controllers;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\FollowUp\Http\Requests\IndexFollowUpsRequest;

final class FollowUpController
{
    public function index(IndexFollowUpsRequest $request): JsonResponse
    {
        return $request->persist();
    }
}
