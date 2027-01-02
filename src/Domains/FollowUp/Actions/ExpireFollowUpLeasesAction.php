<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Actions;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Events\FollowUpLeasesExpiredActionEvent;
use RefactorCircus\BoxOffice\Domains\FollowUp\Events\FollowUpLeasesExpiringActionEvent;
use RefactorCircus\BoxOffice\Domains\FollowUp\Events\FollowUpLeasesExpiringFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Give up on deliveries that outlived their lease (AC 54): a follow-up
 * still `sending` after `lease_expires_at` becomes `unknown`
 * (`lease_expired`). The worker may have died before, during or after the
 * remote call, so it is never retried: a status check or an operator
 * settles it. Its `attempt_id` stays, so the delivery's own answer, should
 * it still arrive, can land. Returns how many expired.
 */
final class ExpireFollowUpLeasesAction extends Action
{
    public const string LEASE_EXPIRED = 'lease_expired';

    protected function handle(?CarbonInterface $now = null): int
    {
        $now = Carbon::instance($now ?? Carbon::now());

        FollowUpLeasesExpiringActionEvent::dispatch($now);

        try {
            $expired = $this->perform($now);
        } catch (Throwable $exception) {
            FollowUpLeasesExpiringFailedActionEvent::dispatch($exception, $now);

            throw $exception;
        }

        FollowUpLeasesExpiredActionEvent::dispatch($expired);

        return $expired;
    }

    private function perform(CarbonInterface $now): int
    {
        return Tables::db()->transaction(fn (): int => FollowUpModel::query()
            ->where('state', FollowUpState::Sending)
            ->where('lease_expires_at', '<=', $now)
            ->update([
                'state' => FollowUpState::Unknown->value,
                'error_code' => self::LEASE_EXPIRED,
                'lease_expires_at' => null,
            ]));
    }
}
