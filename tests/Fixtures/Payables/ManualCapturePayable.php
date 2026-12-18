<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Fixtures\Payables;

use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureMethod;

/**
 * Invoices whose payments are always captured by hand.
 */
final class ManualCapturePayable extends InvoicePayable
{
    public function captureMethod(): ?CaptureMethod
    {
        return CaptureMethod::Manual;
    }
}
