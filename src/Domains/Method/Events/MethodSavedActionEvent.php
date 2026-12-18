<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A stored method was saved, or an existing one for the same token or fingerprint was found (`wasRecentlyCreated` tells which). Null when the token was disabled or removed before and is never saved again.
 */
final class MethodSavedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public ?MethodModel $method,
    ) {}
}
