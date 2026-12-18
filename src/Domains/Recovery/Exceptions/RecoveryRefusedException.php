<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Exceptions;

use RefactorCircus\BoxOffice\Domains\Recovery\Data\RecoveryReport;
use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;

/**
 * An operator's `--apply` was refused by a recovery guard (AC 58, 59):
 * nothing changed, and the refusal is on record (`report->recovery`, outcome
 * `refused`) with every reason.
 */
final class RecoveryRefusedException extends BoxOfficeException
{
    protected int $status = 422;

    public function __construct(public readonly RecoveryReport $report)
    {
        parent::__construct('The recovery was refused: '.implode(' ', $report->refusals));
    }
}
