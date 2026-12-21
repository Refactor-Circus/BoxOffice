<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\BoxOffice\Domains\Webhook\Actions\ListGatewayEventsAction;
use RefactorCircus\BoxOffice\Domains\Webhook\Data\ListGatewayEventsData;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Resources\GatewayEventResource;
use RefactorCircus\BoxOffice\Mcp\Request;

/**
 * `list-gateway-events-tool`: the webhook inbox, for operators with
 * `view_events` (`GET gateway-events`). Never the raw payload.
 */
final class ListGatewayEventsMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', GatewayEventModel::class);
    }

    protected function rules(): array
    {
        return ListGatewayEventsData::rules();
    }

    protected function respond(array $validated): ResponseFactory
    {
        $events = app(ListGatewayEventsAction::class)->execute(ListGatewayEventsData::fromValidated($validated));

        return GatewayEventResource::collection($events)->toStructuredResponse();
    }
}
