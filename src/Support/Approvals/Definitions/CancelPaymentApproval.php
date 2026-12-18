<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Approvals\Definitions;

use RefactorCircus\BoxOffice\Domains\Payment\Data\CancelPaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Approvals\ApprovalSummary;

/**
 * `box-office.payment.cancel`: void a payment before capture. The amount
 * shown is the payment's.
 */
final class CancelPaymentApproval extends ApprovalDefinition
{
    public const string KEY = 'box-office.payment.cancel';

    public function title(): string
    {
        return 'Cancel a payment';
    }

    /**
     * @return array<string, mixed>
     */
    public static function parameters(PaymentModel $payment, CancelPaymentData $data): array
    {
        return ApprovalSummary::forPayment($payment, $payment->money()->toArray()) + ['reason' => $data->reason];
    }

    protected function extraLines(array $parameters): array
    {
        return self::line($parameters, 'reason', 'Reason');
    }
}
