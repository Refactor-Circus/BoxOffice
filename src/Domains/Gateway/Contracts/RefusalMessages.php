<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Contracts;

/**
 * Turns a gateway's refusal code into a message that is safe to show the
 * shopper: it never says a card was flagged for fraud or why a risk check
 * failed. Bind your own implementation to change the wording.
 */
interface RefusalMessages
{
    public function message(?string $code): string;
}
