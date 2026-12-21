<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Http\Requests;

use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Http\Requests\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A request about one payment, bound from `{payment}` by its public id.
 */
abstract class PaymentRouteRequest extends Request
{
    protected function payment(): PaymentModel
    {
        $payment = $this->route('payment');

        return $payment instanceof PaymentModel ? $payment : throw new NotFoundHttpException;
    }
}
