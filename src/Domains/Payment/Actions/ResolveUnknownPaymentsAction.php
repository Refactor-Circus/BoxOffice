<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RetrievesPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\GatewayOutcome;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Events\UnknownPaymentsResolvedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\UnknownPaymentsResolvingActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\UnknownPaymentsResolvingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Look up payments whose outcome is unknown (AC 26): those last changed more
 * than two minutes ago, on a gateway that can look payments up
 * (`RetrievesPayments`). A known answer is recorded through
 * `RecordPaymentResultAction`; no answer, an `unknown` one, or a lookup
 * that fails leaves the payment for a webhook, the next run or an operator.
 * Nothing is ever sent again. Returns how many were resolved.
 */
final class ResolveUnknownPaymentsAction extends Action
{
    public const int AFTER_MINUTES = 2;

    public function __construct(
        private readonly GatewayManager $gateways,
        private readonly RecordPaymentResultAction $recordResult,
    ) {}

    protected function handle(?CarbonInterface $now = null): int
    {
        $before = Carbon::instance($now ?? Carbon::now())->subMinutes(self::AFTER_MINUTES);

        UnknownPaymentsResolvingActionEvent::dispatch($before);

        try {
            $resolved = $this->perform($before);
        } catch (Throwable $exception) {
            UnknownPaymentsResolvingFailedActionEvent::dispatch($exception, $before);

            throw $exception;
        }

        UnknownPaymentsResolvedActionEvent::dispatch($resolved);

        return $resolved;
    }

    private function perform(CarbonInterface $before): int
    {
        $resolved = 0;

        PaymentModel::query()
            ->where('status', PaymentStatus::Unknown)
            ->where('updated_at', '<=', $before)
            ->orderBy('id')
            ->each(function (PaymentModel $payment) use (&$resolved): void {
                $result = $this->lookUp($payment);

                if ($result !== null && $this->recordResult->execute($payment, $result)->applied()) {
                    $resolved++;
                }
            });

        return $resolved;
    }

    /**
     * The gateway's answer, when it has a known one.
     */
    private function lookUp(PaymentModel $payment): ?GatewayResult
    {
        try {
            if (! $this->gateways->supports(RetrievesPayments::class, $payment->gateway)) {
                return null;
            }

            $result = $this->gateways->capability(RetrievesPayments::class, $payment->gateway)->retrieve($payment->reference ?? '', $payment->merchant_reference);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        return $result === null || in_array($result->outcome, [GatewayOutcome::Unknown, GatewayOutcome::NotSent], true) ? null : $result;
    }
}
