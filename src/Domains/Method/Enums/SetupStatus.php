<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Enums;

/**
 * Where a method setup is: waiting on the payer (`requires_action`, such as
 * 3-D Secure), with the gateway (`processing`), or done either way.
 */
enum SetupStatus: string
{
    case RequiresAction = 'requires_action';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
}
