<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Enums;

/**
 * The stored-credential agreement a method was saved under: kept for the
 * payer to reuse (`card_on_file`), charged on a fixed schedule
 * (`subscription`), or charged when needed without a schedule
 * (`unscheduled`).
 */
enum Agreement: string
{
    case CardOnFile = 'card_on_file';
    case Subscription = 'subscription';
    case Unscheduled = 'unscheduled';
}
