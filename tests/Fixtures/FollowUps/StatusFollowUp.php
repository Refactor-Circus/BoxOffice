<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Fixtures\FollowUps;

use Closure;
use RefactorCircus\BoxOffice\Domains\FollowUp\Contracts\ChecksStatus;
use RefactorCircus\BoxOffice\Domains\FollowUp\Contracts\FollowUp;
use RefactorCircus\BoxOffice\Domains\FollowUp\Data\FollowUpOutcome;
use RefactorCircus\BoxOffice\Domains\FollowUp\Data\RemoteStatus;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;

/**
 * A follow-up whose remote status a test scripts: `lookupUsing()` answers
 * (or throws), and a remote record matches when its receipt is the
 * payment's public id.
 */
final class StatusFollowUp implements ChecksStatus, FollowUp
{
    /**
     * @var (Closure(): ?RemoteStatus)|null
     */
    private static ?Closure $lookup = null;

    public static int $lookups = 0;

    /**
     * @param  Closure(): ?RemoteStatus  $lookup
     */
    public static function lookupUsing(Closure $lookup): void
    {
        self::$lookup = $lookup;
    }

    public static function reset(): void
    {
        self::$lookup = null;
        self::$lookups = 0;
    }

    public function appliesTo(PaymentModel $payment): bool
    {
        return false;
    }

    public function deliver(PaymentModel $payment, FollowUpModel $followUp): FollowUpOutcome
    {
        return FollowUpOutcome::delivered();
    }

    public function timeout(): int
    {
        return 30;
    }

    public function lookup(PaymentModel $payment, FollowUpModel $followUp): ?RemoteStatus
    {
        self::$lookups++;

        return self::$lookup === null ? null : (self::$lookup)();
    }

    public function matches(PaymentModel $payment, FollowUpModel $followUp, RemoteStatus $status): bool
    {
        return $status->receipt === $payment->public_id;
    }
}
