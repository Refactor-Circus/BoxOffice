<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Enums;

/**
 * What a gateway notification is about, which decides the action that
 * processes it.
 */
enum EventCategory: string
{
    case Payment = 'payment';
    case Capture = 'capture';
    case Cancel = 'cancel';
    case Refund = 'refund';
    case Dispute = 'dispute';
    case Token = 'token';
    case Other = 'other';
}
