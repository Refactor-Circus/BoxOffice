<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Method\Enums\TokenEventOutcome;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A token lifecycle notification was applied (`applied`), matched no stored method (`unmatched`) or needed nothing (`ignored`). Carries the public id of the method it changed, if any.
 */
final class TokenEventAppliedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $gateway,
        public TokenEventOutcome $outcome,
        public ?string $methodId = null,
    ) {}
}
