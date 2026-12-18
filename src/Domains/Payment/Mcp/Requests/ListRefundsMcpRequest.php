<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ListRefundsAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ListRefundsData;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\RefundResource;
use RefactorCircus\BoxOffice\Mcp\Request;

/**
 * `list-refunds-tool`: a payment's refunds, for whoever may see the
 * payment (`GET payments/{payment}/refunds`).
 */
final class ListRefundsMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('view', $this->payment());
    }

    protected function rules(): array
    {
        return self::paymentRules() + ListRefundsData::rules();
    }

    protected function respond(array $validated): ResponseFactory
    {
        $refunds = app(ListRefundsAction::class)->execute($this->payment(), ListRefundsData::fromValidated($validated));

        return RefundResource::collection($refunds)->toStructuredResponse();
    }
}
