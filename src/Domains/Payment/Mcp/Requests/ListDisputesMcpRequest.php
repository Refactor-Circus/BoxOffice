<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ListDisputesAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ListDisputesData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\DisputeResource;
use RefactorCircus\BoxOffice\Mcp\Request;

/**
 * `list-disputes-tool`: every dispute, for staff with `view_disputes`
 * (`GET disputes`).
 */
final class ListDisputesMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', DisputeModel::class);
    }

    protected function rules(): array
    {
        return ListDisputesData::rules();
    }

    protected function respond(array $validated): ResponseFactory
    {
        return DisputeResource::collection(app(ListDisputesAction::class)->execute(ListDisputesData::fromValidated($validated)))->toStructuredResponse();
    }
}
