<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests;

use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\BoxOffice\Mcp\Request;
use RefactorCircus\BoxOffice\Support\Audit\PaymentHistory;

/**
 * `show-payment-history-tool`: what was done to one payment, newest first,
 * from Keen's audit log. Readable by whoever may see the payment (the
 * history rule BoxOffice gives Keen).
 */
final class ShowPaymentHistoryMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return app(PaymentHistory::class)->allows($this->package(), $this->user(), $this->payment());
    }

    protected function rules(): array
    {
        return self::paymentRules() + PaymentHistory::rules();
    }

    protected function respond(array $validated): Response|ResponseFactory
    {
        $history = app(PaymentHistory::class);

        if (! $history->available($this->package())) {
            return Response::error('No audit log is available, or auditing is turned off for BoxOffice.');
        }

        return Response::structured($history->page($this->package(), $this->payment(), $validated));
    }
}
