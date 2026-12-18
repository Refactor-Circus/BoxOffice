<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Data;

use RefactorCircus\BoxOffice\Domains\Recovery\Enums\RecoveryOutcome;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;

/**
 * What a recovery run did: the `recoveries` row it wrote, what applying
 * does (or did), why applying would be or was refused, and the gateway's
 * view of the payment when its driver can look payments up.
 */
final readonly class RecoveryReport
{
    /**
     * @param  list<string>  $refusals
     * @param  array<string, mixed>|null  $gatewayView
     */
    public function __construct(
        public RecoveryModel $recovery,
        public string $plan,
        public array $refusals = [],
        public ?array $gatewayView = null,
    ) {}

    public function outcome(): RecoveryOutcome
    {
        return RecoveryOutcome::from($this->recovery->outcome);
    }
}
