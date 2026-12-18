<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Method\Actions\ConfirmMethodSetupAction;
use RefactorCircus\BoxOffice\Domains\Method\Data\ConfirmMethodSetupData;
use RefactorCircus\BoxOffice\Domains\Method\Support\MethodSetupResponse;

/**
 * `POST method-setups/{setup}/confirm`: the client SDK's result after a
 * next action. Answers `200` with the setup (and its method once saved),
 * `402 method_declined` or `503 gateway_unavailable`.
 */
final class ConfirmMethodSetupRequest extends MethodSetupRouteRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('update', $this->setup());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ConfirmMethodSetupData::rules();
    }

    public function persist(): JsonResponse
    {
        $setup = app(ConfirmMethodSetupAction::class)->execute($this->setup(), ConfirmMethodSetupData::fromValidated($this->validated()));

        return MethodSetupResponse::show($setup);
    }
}
