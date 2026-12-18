<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A stored-credential consent is about to be appended to the ledger. Carries the payer, agreement and source only.
 */
final class ConsentRecordingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $payerType,
        public string $payerId,
        public Agreement $agreement,
        public string $source,
    ) {}
}
