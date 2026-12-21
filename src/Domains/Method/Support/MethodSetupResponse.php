<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Support;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Method\Data\MethodSetupResult;
use RefactorCircus\BoxOffice\Domains\Method\Enums\SetupStatus;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Domains\Method\Resources\MethodResource;
use RefactorCircus\BoxOffice\Domains\Method\Resources\MethodSetupResource;
use RefactorCircus\BoxOffice\Support\Problems\Problem;

/**
 * How the API answers with a method setup (D-18):
 *
 * - `created()` (`POST methods`): `201` with the saved method once the setup
 *   succeeded, `202` with the setup while it waits (`requires_action`,
 *   `processing`);
 * - `show()` (confirm, show): `200` with the setup;
 * - a failed setup either way: `402 method_declined` when the gateway
 *   refused it, `503 gateway_unavailable` when nothing reached it, both
 *   carrying the setup under `setup`. A retry needs a new `Idempotency-Key`.
 */
final class MethodSetupResponse
{
    public static function created(MethodSetupModel $setup): JsonResponse
    {
        $setup->loadMissing('method');
        $method = $setup->method;

        if ($setup->status === SetupStatus::Succeeded && $method instanceof MethodModel) {
            return new MethodResource($method)->response()->setStatusCode(201);
        }

        return self::show($setup, 202);
    }

    public static function show(MethodSetupModel $setup, int $status = 200): JsonResponse
    {
        $setup->loadMissing('method');
        $resource = new MethodSetupResource($setup);

        if ($setup->status !== SetupStatus::Failed) {
            return $resource->response()->setStatusCode($status);
        }

        $body = ['setup' => $resource->resolve(request())];

        if ($setup->failure_code === MethodSetupResult::GATEWAY_UNAVAILABLE) {
            return Problem::make('gateway_unavailable', 503, 'The payment gateway could not be reached. Nothing was saved.')->with($body)->toResponse();
        }

        return Problem::make('method_declined', 402, 'The payment method could not be saved.')->with($body)->toResponse();
    }
}
