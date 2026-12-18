<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Support;

use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\RefundStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * What a payment still has to capture or refund, counting the operations
 * still in flight (`pending` or `unknown`) as taken, so two requests at
 * once can never together exceed it. Read it under the payment's lock.
 */
final class Remaining
{
    /**
     * `amount_capturable_minor` less the captures in flight.
     */
    public static function capturable(PaymentModel $payment): Money
    {
        $inFlight = (int) CaptureModel::query()
            ->where('payment_id', $payment->id)
            ->whereIn('status', [CaptureStatus::Pending, CaptureStatus::Unknown])
            ->sum('amount_minor');

        return Money::of(max(0, $payment->amount_capturable_minor - $inFlight), $payment->currency());
    }

    /**
     * `amount_captured_minor - amount_refunded_minor` less the refunds in
     * flight (failed and canceled refunds take nothing).
     */
    public static function refundable(PaymentModel $payment): Money
    {
        $inFlight = (int) RefundModel::query()
            ->where('payment_id', $payment->id)
            ->whereIn('status', [RefundStatus::Pending, RefundStatus::Unknown])
            ->sum('amount_minor');

        return Money::of(max(0, $payment->amount_captured_minor - $payment->amount_refunded_minor - $inFlight), $payment->currency());
    }
}
