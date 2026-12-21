<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Enums;

/**
 * Who started the payment: the `customer` (a cardholder-initiated
 * transaction, CIT) or the `merchant` (a merchant-initiated transaction,
 * MIT, such as a scheduled charge of a stored method).
 */
enum Initiator: string
{
    case Customer = 'customer';
    case Merchant = 'merchant';
}
