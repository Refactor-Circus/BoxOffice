<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Fixtures\Payables;

/**
 * Invoices in Kuwaiti dinar, with three minor digits: 1250 is 1.250 KWD.
 */
final class DinarPayable extends InvoicePayable
{
    public function currency(): string
    {
        return 'KWD';
    }
}
