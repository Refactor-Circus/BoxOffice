<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Webhook\Actions\ListGatewayEventsAction;
use RefactorCircus\BoxOffice\Domains\Webhook\Data\ListGatewayEventsData;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Resources\GatewayEventResource;
use RefactorCircus\BoxOffice\Http\Requests\Request;

/**
 * `GET gateway-events`: the webhook inbox, for staff with `view_events`
 * (`box-office.events.view`), filtered by `status`, `category` and
 * `gateway`.
 */
final class IndexGatewayEventsRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', GatewayEventModel::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ListGatewayEventsData::rules();
    }

    public function persist(): JsonResponse
    {
        $events = app(ListGatewayEventsAction::class)->execute(ListGatewayEventsData::fromValidated($this->validated()));

        return GatewayEventResource::collection($events)->response();
    }
}
