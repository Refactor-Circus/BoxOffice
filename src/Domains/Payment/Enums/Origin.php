<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Enums;

/**
 * Who made a capture or refund: BoxOffice (`package`), or something else,
 * such as the gateway's dashboard or an ERP, learnt of by webhook
 * (`external`).
 */
enum Origin: string
{
    case Package = 'package';
    case External = 'external';
}
