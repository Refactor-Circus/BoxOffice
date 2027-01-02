<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Actions;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\RecordPaymentResultAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentResult;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\RecoveryData;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\RecoveryReport;
use RefactorCircus\BoxOffice\Domains\Recovery\Enums\RecoveryOutcome;
use RefactorCircus\BoxOffice\Domains\Recovery\Events\PaymentRecoveredActionEvent;
use RefactorCircus\BoxOffice\Domains\Recovery\Events\PaymentRecoveringActionEvent;
use RefactorCircus\BoxOffice\Domains\Recovery\Events\PaymentRecoveringFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Recovery\Exceptions\RecoveryRefusedException;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Support\GatewayView;
use RefactorCircus\BoxOffice\Domains\Recovery\Support\RecoveryGuard;
use RefactorCircus\BoxOffice\Domains\Recovery\Support\RecoveryLog;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Settle a payment stuck `unknown`, `processing` or `requires_action` on an
 * operator's evidence (AC 58, D-15), never by calling a gateway method that
 * changes anything:
 *
 * - `confirmed_present`: the gateway holds an authorisation; recorded as
 *   authorised (`requires_capture` for a manual capture, else `succeeded`)
 *   with the given gateway reference, else the one the gateway view shows;
 * - `confirmed_absent`: the gateway took nothing; recorded as `failed`
 *   (`recovered_absent`), which releases its claims.
 *
 * Both go through `RecordPaymentResultAction` (as a savepoint of the
 * recovery's transaction), so payable hooks, follow-ups and events run as
 * for a gateway answer. The gateway's view (`RetrievesPayments`) is shown
 * when the driver has it, and an apply it contradicts is refused.
 *
 * A preview changes nothing but its `recoveries` row. An apply that a guard
 * refuses writes a `refused` row and throws `RecoveryRefusedException`.
 */
final class RecoverPaymentAction extends Action
{
    public const string ABSENT = 'recovered_absent';

    /**
     * @var list<string>
     */
    public const array RECOVERABLE = ['unknown', 'processing', 'requires_action'];

    public function __construct(
        private readonly RecordPaymentResultAction $recordResult,
        private readonly RecoveryGuard $guard,
        private readonly GatewayView $gatewayView,
    ) {}

    /**
     * @throws RecoveryRefusedException
     */
    protected function handle(PaymentModel $payment, RecoveryData $data): RecoveryReport
    {
        $announced = [$payment->public_id, $data->confirmation(), $data->apply];

        PaymentRecoveringActionEvent::dispatch(...$announced);

        try {
            $report = $this->perform($payment, $data);
        } catch (Throwable $exception) {
            PaymentRecoveringFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        PaymentRecoveredActionEvent::dispatch($report->recovery);

        return $report;
    }

    private function perform(PaymentModel $payment, RecoveryData $data): RecoveryReport
    {
        $view = $this->gatewayView->of($payment);
        $plan = $this->plan($payment, $data, $view);

        if (! $data->apply) {
            $recovery = $this->log($payment, $data, $view, RecoveryOutcome::Previewed);

            return new RecoveryReport($recovery, $plan, $this->refusals($payment, $data, $view), $view);
        }

        $report = Tables::db()->transaction(function () use ($payment, $data, $view, $plan): ?RecoveryReport {
            if ($payment->customer_id !== null) {
                CustomerModel::query()->whereKey($payment->customer_id)->lockForUpdate()->first();
            }

            $locked = PaymentModel::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($this->refusals($locked, $data, $view) !== []) {
                return null;
            }

            $previous = self::state($locked);
            $recorded = $this->recordResult->execute($locked, $this->result($locked, $data, $view));
            $outcome = $recorded->applied() ? RecoveryOutcome::Applied : RecoveryOutcome::NotApplied;

            return new RecoveryReport($this->log($locked, $data, $view, $outcome, $previous), $plan, [], $view);
        });

        $payment->refresh();

        if ($report === null) {
            $refused = new RecoveryReport($this->log($payment, $data, $view, RecoveryOutcome::Refused), $plan, $this->refusals($payment, $data, $view), $view);

            throw new RecoveryRefusedException($refused);
        }

        return $report;
    }

    /**
     * @param  array<string, mixed>|null  $view
     * @return list<string>
     */
    private function refusals(PaymentModel $payment, RecoveryData $data, ?array $view): array
    {
        $refusals = $this->guard->refusals($data, 'payment', $payment->status->value, self::RECOVERABLE, $payment->updated_at);
        $contradiction = GatewayView::contradiction($view, $data->confirmation());

        return $contradiction === null ? $refusals : [...$refusals, $contradiction];
    }

    /**
     * @param  array<string, mixed>|null  $view
     */
    private function result(PaymentModel $payment, RecoveryData $data, ?array $view): PaymentResult
    {
        if ($data->confirmation() === 'absent') {
            return PaymentResult::failed(self::ABSENT, 'An operator confirmed the gateway took no payment.');
        }

        $reference = $data->remoteReference ?? (is_string($view['reference'] ?? null) ? $view['reference'] : null);

        return PaymentResult::fromGateway(GatewayResult::authorised($reference), $payment->capture_method);
    }

    /**
     * @param  array<string, mixed>|null  $view
     */
    private function plan(PaymentModel $payment, RecoveryData $data, ?array $view): string
    {
        return match ($data->confirmation()) {
            'absent' => sprintf('Record payment %s as failed (%s), releasing its claims.', $payment->public_id, self::ABSENT),
            'present' => sprintf('Record payment %s as %s.', $payment->public_id, $this->result($payment, $data, $view)->status->value),
            default => sprintf('Nothing until the gateway is confirmed to hold (or not hold) payment %s.', $payment->public_id),
        };
    }

    /**
     * @param  array<string, mixed>|null  $view
     * @param  array<string, mixed>|null  $previous
     */
    private function log(PaymentModel $payment, RecoveryData $data, ?array $view, RecoveryOutcome $outcome, ?array $previous = null): RecoveryModel
    {
        return RecoveryLog::write(
            $payment,
            'payment',
            $payment->public_id,
            'payment.'.($data->confirmation() ?? 'unconfirmed'),
            $data->actor,
            $data->evidence,
            $previous ?? self::state($payment),
            $view,
            $outcome,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function state(PaymentModel $payment): array
    {
        return [
            'status' => $payment->status->value,
            'reference' => $payment->reference,
            'failure_code' => $payment->failure_code,
            'amount_minor' => $payment->amount_minor,
            'currency' => $payment->currency,
            'updated_at' => $payment->updated_at?->toIso8601String(),
        ];
    }
}
