<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\TokenEvent;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A token lifecycle notification is about to be applied to the stored methods. Carries the gateway name and what happened to the token, never the token.
 */
final class TokenEventApplyingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $gateway,
        public ?TokenEvent $event,
    ) {}
}
