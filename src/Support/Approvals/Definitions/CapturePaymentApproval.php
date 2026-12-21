<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Approvals\Definitions;

use RefactorCircus\BoxOffice\Domains\Payment\Data\CapturePaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Approvals\ApprovalSummary;

/**
 * `box-office.payment.capture`: take authorised funds.
 */
final class CapturePaymentApproval extends ApprovalDefinition
{
    public const string KEY = 'box-office.payment.capture';

    public function title(): string
    {
        return 'Capture a payment';
    }

    /**
     * @param  array{value: int, currency: string}  $amount  the amount it will take: the one asked for, else all that remains
     * @return array<string, mixed>
     */
    public static function parameters(PaymentModel $payment, CapturePaymentData $data, array $amount): array
    {
        return ApprovalSummary::forPayment($payment, $amount) + ['final' => $data->final];
    }

    protected function extraLines(array $parameters): array
    {
        return ($parameters['final'] ?? false) === true ? ['Final capture' => 'Yes, the rest is released'] : [];
    }
}
