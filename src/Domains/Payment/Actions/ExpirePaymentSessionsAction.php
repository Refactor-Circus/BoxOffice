<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentResult;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentSessionsExpiredActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentSessionsExpiringActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentSessionsExpiringFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Cancel payments still waiting in a client session older than
 * `box-office.sessions.ttl_minutes` (60), with the reason
 * `session_expired`: their claims are released and `Payable::cancel()`
 * runs. Each goes through `RecordPaymentResultAction`, so a session paid
 * meanwhile (its webhook recorded first) is left alone. Returns how many
 * were canceled. The schedule calls it through `box-office:dispatch-pending`.
 */
final class ExpirePaymentSessionsAction extends Action
{
    public const string REASON = 'session_expired';

    public function __construct(
        private readonly RecordPaymentResultAction $recordResult,
        private readonly Repository $config,
    ) {}

    protected function handle(?CarbonInterface $now = null): int
    {
        $minutes = $this->config->get('box-office.sessions.ttl_minutes', 60);
        $before = Carbon::instance($now ?? Carbon::now())->subMinutes(is_numeric($minutes) ? max(1, (int) $minutes) : 60);

        PaymentSessionsExpiringActionEvent::dispatch($before);

        try {
            $expired = $this->perform($before);
        } catch (Throwable $exception) {
            PaymentSessionsExpiringFailedActionEvent::dispatch($exception, $before);

            throw $exception;
        }

        PaymentSessionsExpiredActionEvent::dispatch($expired);

        return $expired;
    }

    private function perform(CarbonInterface $before): int
    {
        $expired = 0;

        PaymentModel::query()
            ->where('status', PaymentStatus::RequiresPaymentMethod)
            ->where('created_at', '<=', $before)
            ->orderBy('id')
            ->each(function (PaymentModel $payment) use (&$expired): void {
                if ($this->recordResult->execute($payment, PaymentResult::canceled(self::REASON))->applied()) {
                    $expired++;
                }
            });

        return $expired;
    }
}
