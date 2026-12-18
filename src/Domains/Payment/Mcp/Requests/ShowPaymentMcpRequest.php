<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ShowPaymentAction;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentResource;
use RefactorCircus\BoxOffice\Mcp\Request;

/**
 * `show-payment-tool`: one payment with its lines, method, captures,
 * refunds and disputes, for whoever may see it (`GET payments/{payment}`).
 */
final class ShowPaymentMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('view', $this->payment());
    }

    protected function rules(): array
    {
        return self::paymentRules();
    }

    protected function respond(array $validated): ResponseFactory
    {
        return (new PaymentResource(app(ShowPaymentAction::class)->execute($this->payment())))->toStructuredResponse();
    }
}
