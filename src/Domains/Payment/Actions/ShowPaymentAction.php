<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\Keystone\Actions\Action;

/**
 * A payment with its lines, stored method, captures, refunds and
 * disputes. Reads only, so it has no events.
 */
final class ShowPaymentAction extends Action
{
    protected function handle(PaymentModel $payment): PaymentModel
    {
        return $payment->load(['lines', 'method', 'captures', 'refunds', 'disputes']);
    }
}
