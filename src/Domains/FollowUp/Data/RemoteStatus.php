<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Data;

/**
 * What a remote system holds for a follow-up, as `ChecksStatus::lookup()`
 * reports it: its delivery state and processing state (the remote's own
 * words, kept for operators), whether those are final (no further check
 * needed), and its receipt when it gives one.
 */
final readonly class RemoteStatus
{
    public function __construct(
        public ?string $deliveryState = null,
        public ?string $processorState = null,
        public bool $final = true,
        public ?string $receipt = null,
    ) {}
}
