<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Actions;

use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\RecordCaptureResultAction;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\RecordRefundResultAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CaptureResult;
use RefactorCircus\BoxOffice\Domains\Payment\Data\RefundResult;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\RecoveryData;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\RecoveryReport;
use RefactorCircus\BoxOffice\Domains\Recovery\Enums\RecoveryOutcome;
use RefactorCircus\BoxOffice\Domains\Recovery\Events\OperationRecoveredActionEvent;
use RefactorCircus\BoxOffice\Domains\Recovery\Events\OperationRecoveringActionEvent;
use RefactorCircus\BoxOffice\Domains\Recovery\Events\OperationRecoveringFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Recovery\Exceptions\RecoveryRefusedException;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Support\GatewayView;
use RefactorCircus\BoxOffice\Domains\Recovery\Support\RecoveryGuard;
use RefactorCircus\BoxOffice\Domains\Recovery\Support\RecoveryLog;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Settle a capture or refund stuck `pending` or `unknown` on an operator's
 * evidence (AC 58), never calling the gateway to capture or refund again:
 *
 * - `confirmed_present`: the gateway made it; recorded `succeeded` (with
 *   the given gateway reference), adding to the payment's captured or
 *   refunded total;
 * - `confirmed_absent`: it never happened; recorded `failed`
 *   (`recovered_absent`), freeing the amount again.
 *
 * Through `RecordCaptureResultAction` / `RecordRefundResultAction`, so the
 * payment moves and the payable is told as for a webhook. The gateway's
 * view of the payment is shown when the driver can look it up. Every run
 * writes a `recoveries` row; a refused apply throws
 * `RecoveryRefusedException`.
 */
final class RecoverOperationAction extends Action
{
    public const string ABSENT = 'recovered_absent';

    /**
     * @var list<string>
     */
    public const array RECOVERABLE = ['pending', 'unknown'];

    public function __construct(
        private readonly RecordCaptureResultAction $recordCapture,
        private readonly RecordRefundResultAction $recordRefund,
        private readonly RecoveryGuard $guard,
        private readonly GatewayView $gatewayView,
    ) {}

    /**
     * @throws RecoveryRefusedException
     */
    protected function handle(CaptureModel|RefundModel $operation, RecoveryData $data): RecoveryReport
    {
        $announced = [$operation->public_id, $data->confirmation(), $data->apply];

        OperationRecoveringActionEvent::dispatch(...$announced);

        try {
            $report = $this->perform($operation, $data);
        } catch (Throwable $exception) {
            OperationRecoveringFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        OperationRecoveredActionEvent::dispatch($report->recovery);

        return $report;
    }

    private function perform(CaptureModel|RefundModel $operation, RecoveryData $data): RecoveryReport
    {
        $payment = $operation->payment;
        $view = $this->gatewayView->of($payment);
        $plan = $this->plan($operation, $data);

        if (! $data->apply) {
            return new RecoveryReport($this->log($payment, $operation, $data, $view, RecoveryOutcome::Previewed), $plan, $this->refusals($payment, $operation, $data), $view);
        }

        $report = Tables::db()->transaction(function () use ($payment, $operation, $data, $view, $plan): ?RecoveryReport {
            if ($payment->customer_id !== null) {
                CustomerModel::query()->whereKey($payment->customer_id)->lockForUpdate()->first();
            }

            $lockedPayment = PaymentModel::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $locked = $operation::query()->whereKey($operation->id)->lockForUpdate()->firstOrFail();

            if ($this->refusals($lockedPayment, $locked, $data) !== []) {
                return null;
            }

            $previous = self::state($locked);
            $applied = $this->record($lockedPayment, $locked, $data);
            $outcome = $applied ? RecoveryOutcome::Applied : RecoveryOutcome::NotApplied;

            return new RecoveryReport($this->log($lockedPayment, $locked, $data, $view, $outcome, $previous), $plan, [], $view);
        });

        $operation->refresh();

        if ($report === null) {
            $refused = new RecoveryReport($this->log($payment, $operation, $data, $view, RecoveryOutcome::Refused), $plan, $this->refusals($payment->refresh(), $operation, $data), $view);

            throw new RecoveryRefusedException($refused);
        }

        return $report;
    }

    /**
     * Record the confirmed outcome through the operation's record action.
     */
    private function record(PaymentModel $payment, CaptureModel|RefundModel $operation, RecoveryData $data): bool
    {
        $absent = $data->confirmation() === 'absent';

        if ($operation instanceof CaptureModel) {
            $result = $absent ? CaptureResult::failed(self::ABSENT) : CaptureResult::succeeded($data->remoteReference, final: $operation->final);

            return $this->recordCapture->execute($payment, $result, $operation)->applied();
        }

        $result = $absent ? RefundResult::failed(self::ABSENT) : RefundResult::succeeded($data->remoteReference);

        return $this->recordRefund->execute($payment, $result, $operation)->applied();
    }

    /**
     * @return list<string>
     */
    private function refusals(PaymentModel $payment, CaptureModel|RefundModel $operation, RecoveryData $data): array
    {
        $lastChange = $operation->updated_at;

        if ($payment->updated_at !== null && ($lastChange === null || $payment->updated_at->greaterThan($lastChange))) {
            $lastChange = Carbon::instance($payment->updated_at);
        }

        return $this->guard->refusals($data, self::kind($operation), $operation->status->value, self::RECOVERABLE, $lastChange);
    }

    private function plan(CaptureModel|RefundModel $operation, RecoveryData $data): string
    {
        return match ($data->confirmation()) {
            'absent' => sprintf('Record %s %s as failed (%s).', self::kind($operation), $operation->public_id, self::ABSENT),
            'present' => sprintf('Record %s %s as succeeded.', self::kind($operation), $operation->public_id),
            default => sprintf('Nothing until the gateway is confirmed to hold (or not hold) %s %s.', self::kind($operation), $operation->public_id),
        };
    }

    /**
     * @param  array<string, mixed>|null  $view
     * @param  array<string, mixed>|null  $previous
     */
    private function log(PaymentModel $payment, CaptureModel|RefundModel $operation, RecoveryData $data, ?array $view, RecoveryOutcome $outcome, ?array $previous = null): RecoveryModel
    {
        return RecoveryLog::write(
            $payment,
            self::kind($operation),
            $operation->public_id,
            self::kind($operation).'.'.($data->confirmation() ?? 'unconfirmed'),
            $data->actor,
            $data->evidence,
            $previous ?? self::state($operation),
            $view,
            $outcome,
        );
    }

    private static function kind(CaptureModel|RefundModel $operation): string
    {
        return $operation instanceof CaptureModel ? 'capture' : 'refund';
    }

    /**
     * @return array<string, mixed>
     */
    private static function state(CaptureModel|RefundModel $operation): array
    {
        return [
            'status' => $operation->status->value,
            'origin' => $operation->origin->value,
            'reference' => $operation->reference,
            'failure_code' => $operation->failure_code,
            'amount_minor' => $operation->amount_minor,
            'currency' => $operation->currency,
            'updated_at' => $operation->updated_at?->toIso8601String(),
        ];
    }
}
