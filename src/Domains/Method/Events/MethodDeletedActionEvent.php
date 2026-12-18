<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A stored method was removed (soft-deleted), its token disabled at the gateway when the driver supports it.
 */
final class MethodDeletedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public MethodModel $method,
    ) {}
}
