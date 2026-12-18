<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Fixtures\Payables;

/**
 * Invoices in Japanese yen, which has no minor unit: 1250 is ¥1,250.
 */
final class YenPayable extends InvoicePayable
{
    public function currency(): string
    {
        return 'JPY';
    }
}
