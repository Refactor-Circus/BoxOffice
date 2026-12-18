<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Enums;

/**
 * The method types BoxOffice knows by name. A method's `type` column is a
 * string, so a driver may add its own (`sepa_debit`, `ideal`, ...); these
 * are the built-ins.
 */
enum MethodType: string
{
    case Card = 'card';
    case BankAccount = 'bank_account';
}
