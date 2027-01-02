<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ProcessGatewayEventAction` threw after it announced
 * `GatewayEventProcessingActionEvent`. Carries what that event does, plus
 * the exception, which still reaches the caller.
 */
final class GatewayEventProcessingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $publicId,
        public EventCategory $category,
    ) {}
}
