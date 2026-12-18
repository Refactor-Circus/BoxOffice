<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Enums;

/**
 * How the payment uses a stored credential, in the card networks' framework:
 * `none`, the `first` use that stores it, or a `subsequent` use of a stored
 * one.
 */
enum StoredCredentialUsage: string
{
    case None = 'none';
    case First = 'first';
    case Subsequent = 'subsequent';
}
