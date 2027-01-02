<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payer\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayScope;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `EnsureCustomerAction` threw after it announced
 * `CustomerEnsuringActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class CustomerEnsuringFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $payerType,
        public string $payerId,
        public GatewayScope $scope,
    ) {}
}
