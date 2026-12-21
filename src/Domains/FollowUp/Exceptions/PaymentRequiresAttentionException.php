<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Exceptions;

use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;

/**
 * Something about a payment needs an operator (AC 55): an unknown outcome,
 * a payment, capture or refund stuck in flight, a dispute nearing its
 * evidence deadline, or a follow-up that is unknown, failed or does not
 * match the remote system. Reported (never thrown at a caller) at most once
 * a day per issue. It carries only the public id of what needs attention
 * and the issue, never amounts, payers or payloads.
 */
final class PaymentRequiresAttentionException extends BoxOfficeException
{
    protected int $status = 500;

    public function __construct(public readonly string $publicId, public readonly string $issue)
    {
        parent::__construct(sprintf('[%s] requires attention: %s.', $publicId, $issue));
    }
}
