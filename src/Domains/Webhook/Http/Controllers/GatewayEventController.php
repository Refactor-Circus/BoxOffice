<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Http\Controllers;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Webhook\Http\Requests\IndexGatewayEventsRequest;
use RefactorCircus\BoxOffice\Domains\Webhook\Http\Requests\ReplayGatewayEventRequest;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;

final class GatewayEventController
{
    public function index(IndexGatewayEventsRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function replay(ReplayGatewayEventRequest $request, GatewayEventModel $event): JsonResponse
    {
        return $request->persist();
    }
}
