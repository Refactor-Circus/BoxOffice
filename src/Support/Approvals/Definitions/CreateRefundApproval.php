<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Approvals\Definitions;

use RefactorCircus\BoxOffice\Domains\Payment\Data\CreateRefundData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Approvals\ApprovalSummary;

/**
 * `box-office.refund.create`: give captured funds back.
 */
final class CreateRefundApproval extends ApprovalDefinition
{
    public const string KEY = 'box-office.refund.create';

    public function title(): string
    {
        return 'Refund a payment';
    }

    /**
     * @param  array{value: int, currency: string}  $amount  the amount it will take: the one asked for, else all that remains
     * @return array<string, mixed>
     */
    public static function parameters(PaymentModel $payment, CreateRefundData $data, array $amount): array
    {
        return ApprovalSummary::forPayment($payment, $amount) + [
            'reason' => $data->reason?->value,
            'metadata' => $data->metadata,
        ];
    }

    protected function extraLines(array $parameters): array
    {
        return self::line($parameters, 'reason', 'Reason');
    }
}
