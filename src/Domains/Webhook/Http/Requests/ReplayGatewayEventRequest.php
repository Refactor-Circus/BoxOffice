<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Webhook\Actions\ReplayGatewayEventAction;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Resources\GatewayEventResource;
use RefactorCircus\BoxOffice\Http\Requests\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * `POST gateway-events/{event}/replay`: process a stored event again, for
 * staff with `replay_events` (`box-office.events.replay`). Only a failed,
 * unmatched or mismatched event unless `force` is true (`422` under
 * `event` otherwise). Answers `200` with the event as processing left it.
 */
final class ReplayGatewayEventRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('replay', $this->event());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'force' => ['sometimes', 'boolean'],
        ];
    }

    public function persist(): JsonResponse
    {
        $event = app(ReplayGatewayEventAction::class)->execute($this->event(), $this->boolean('force'));

        return GatewayEventResource::make($event)->response();
    }

    private function event(): GatewayEventModel
    {
        $event = $this->route('event');

        return $event instanceof GatewayEventModel ? $event : throw new NotFoundHttpException;
    }
}
