<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Fixtures\FollowUps;

use Closure;
use RefactorCircus\BoxOffice\Domains\FollowUp\Contracts\FollowUp;
use RefactorCircus\BoxOffice\Domains\FollowUp\Data\FollowUpOutcome;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;

/**
 * A follow-up whose delivery a test scripts: `deliverUsing()` decides the
 * outcome (or throws), and every delivery is counted with the follow-up as
 * it was when delivered.
 */
final class ScriptedFollowUp implements FollowUp
{
    /**
     * @var (Closure(FollowUpModel): FollowUpOutcome)|null
     */
    private static ?Closure $deliver = null;

    /**
     * @var list<array<string, mixed>>
     */
    private static array $deliveries = [];

    public static int $timeout = 30;

    /**
     * @param  Closure(FollowUpModel): FollowUpOutcome  $deliver
     */
    public static function deliverUsing(Closure $deliver): void
    {
        self::$deliver = $deliver;
    }

    public static function reset(): void
    {
        self::$deliver = null;
        self::$deliveries = [];
        self::$timeout = 30;
    }

    /**
     * Each delivery's follow-up attributes, as the handler saw them.
     *
     * @return list<array<string, mixed>>
     */
    public static function deliveries(): array
    {
        return self::$deliveries;
    }

    public function appliesTo(PaymentModel $payment): bool
    {
        return true;
    }

    public function deliver(PaymentModel $payment, FollowUpModel $followUp): FollowUpOutcome
    {
        self::$deliveries[] = $followUp->fresh()?->getAttributes() ?? [];

        return self::$deliver === null ? FollowUpOutcome::delivered('RCPT-1') : (self::$deliver)($followUp);
    }

    public function timeout(): int
    {
        return self::$timeout;
    }
}
