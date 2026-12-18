<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Approvals\Definitions;

use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payable\Data\PreparedPayable;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CreatePaymentData;
use RefactorCircus\BoxOffice\Support\Approvals\ApprovalSummary;

/**
 * `box-office.payment.create`: charge a payable to a stored method (an
 * agent's `create-payment-tool`, or staff paying for another payer).
 */
final class CreatePaymentApproval extends ApprovalDefinition
{
    public const string KEY = 'box-office.payment.create';

    public function title(): string
    {
        return 'Make a payment';
    }

    /**
     * The payment as it will be made: the priced payable, the payer, the
     * method and the request's own fields.
     *
     * @return array<string, mixed>
     */
    public static function parameters(CreatePaymentData $data, Payer $payer, PreparedPayable $prepared, ?MethodModel $method): array
    {
        return [
            'amount' => $prepared->total->toArray(),
            'payable' => $prepared->displayName !== '' ? $prepared->displayName : $data->payableType,
            'payer' => ApprovalSummary::payerLabel($payer),
            'method' => $method === null ? null : ApprovalSummary::method($method),
            'request' => [
                'payable_type' => $data->payableType,
                'payable' => $data->payable,
                'payment_method' => $data->storedMethodId() ?? 'gateway_payload',
                'capture_method' => $data->captureMethod?->value,
                'setup_future_usage' => $data->setupFutureUsage->value,
            ],
        ];
    }
}
