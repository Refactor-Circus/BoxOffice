<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Enums;

/**
 * When an authorised payment is captured: at once (`automatic`) or by a
 * later capture call (`manual`), holding the funds meanwhile.
 */
enum CaptureMethod: string
{
    case Automatic = 'automatic';
    case Manual = 'manual';
}
