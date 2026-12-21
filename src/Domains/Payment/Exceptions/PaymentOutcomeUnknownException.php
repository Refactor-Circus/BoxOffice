<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Exceptions;

use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;

/**
 * A gateway call failed after it may have been sent, so nobody knows
 * whether the payment went through: it is `unknown`, never sent again, and
 * waits for a webhook, a lookup or an operator. Reported, never shown to
 * the shopper. It carries only the payment's public id and the kind of
 * failure, never the original exception (whose message may hold a request
 * or response body).
 */
final class PaymentOutcomeUnknownException extends BoxOfficeException
{
    protected int $status = 500;

    public function __construct(string $message, public readonly string $paymentId)
    {
        parent::__construct($message);
    }

    public static function for(string $paymentId, string $operation, ?string $failure = null): self
    {
        return new self(sprintf('The outcome of the [%s] call for payment [%s] is unknown%s.', $operation, $paymentId, $failure === null ? '' : ' ('.$failure.')'), $paymentId);
    }
}
