<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Enums;

/**
 * Why a refund is made, as the API accepts it. Drivers map it to their
 * gateway's own vocabulary.
 */
enum RefundReason: string
{
    case Duplicate = 'duplicate';
    case Fraudulent = 'fraudulent';
    case RequestedByCustomer = 'requested_by_customer';
    case Other = 'other';
}
