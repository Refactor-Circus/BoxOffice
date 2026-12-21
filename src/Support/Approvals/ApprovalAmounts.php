<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Approvals;

use RefactorCircus\BoxOffice\Domains\Payment\Data\AmountData;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CapturePaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CreateRefundData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Support\Remaining;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * The amount a gated capture or refund takes, pinned before it is approved
 * (PSD2 dynamic linking: what runs is what the holder saw). A request
 * without an amount ("all that remains") gets the remaining amount written
 * in, so a capture or refund landing between approval and use cannot change
 * it; the action then refuses it like any amount over what remains. With
 * nothing left, the request is left as it was, for the action to refuse.
 */
final class ApprovalAmounts
{
    public static function capture(PaymentModel $payment, CapturePaymentData $data): CapturePaymentData
    {
        $amount = self::pinned($data->amount, Remaining::capturable($payment));

        return $amount === $data->amount ? $data : new CapturePaymentData($amount, $data->final);
    }

    public static function refund(PaymentModel $payment, CreateRefundData $data): CreateRefundData
    {
        $amount = self::pinned($data->amount, Remaining::refundable($payment));

        return $amount === $data->amount ? $data : new CreateRefundData($amount, $data->reason, $data->metadata);
    }

    /**
     * The amount as the summary shows it: the one asked for, else what
     * remains (zero when nothing does).
     *
     * @return array{value: int, currency: string}
     */
    public static function of(?AmountData $amount, PaymentModel $payment): array
    {
        return $amount === null
            ? ['value' => 0, 'currency' => $payment->currency]
            : ['value' => $amount->value, 'currency' => $amount->currencyCode()];
    }

    private static function pinned(?AmountData $amount, Money $remaining): ?AmountData
    {
        if ($amount !== null || $remaining->isZero()) {
            return $amount;
        }

        return new AmountData($remaining->minor, $remaining->currencyCode());
    }
}
