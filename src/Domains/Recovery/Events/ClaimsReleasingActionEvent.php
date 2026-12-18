<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * Named claims of a terminal payment are about to be previewed or released.
 */
final class ClaimsReleasingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  list<string>  $keys
     */
    public function __construct(
        public string $paymentId,
        public array $keys,
        public bool $apply,
    ) {}
}
