<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Enums;

/**
 * Where a method setup is: waiting on the payer (`requires_action`, such as
 * 3-D Secure), with the gateway (`processing`), or done either way.
 *
 * `requires_action` and `processing` move between each other and to either
 * end; `succeeded` and `failed` are terminal.
 */
enum SetupStatus: string
{
    case RequiresAction = 'requires_action';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function isTerminal(): bool
    {
        return $this === self::Succeeded || $this === self::Failed;
    }

    /**
     * Whether a setup in this status may move to the other. The same status
     * is not a move.
     */
    public function canTransitionTo(self $status): bool
    {
        return $status !== $this && ! $this->isTerminal();
    }
}
