<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Fixtures\FollowUps;

use RefactorCircus\BoxOffice\Domains\FollowUp\Contracts\FollowUp;
use RefactorCircus\BoxOffice\Domains\FollowUp\Data\FollowUpOutcome;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;

/**
 * A follow-up for every payment, delivered at once.
 */
final class RecordingFollowUp implements FollowUp
{
    public function appliesTo(PaymentModel $payment): bool
    {
        return true;
    }

    public function deliver(PaymentModel $payment, FollowUpModel $followUp): FollowUpOutcome
    {
        return FollowUpOutcome::delivered();
    }

    public function timeout(): int
    {
        return 30;
    }
}
