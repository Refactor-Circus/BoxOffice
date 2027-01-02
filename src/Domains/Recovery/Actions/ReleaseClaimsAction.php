<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Actions;

use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\ClaimModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\RecoveryReport;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\ReleaseClaimsData;
use RefactorCircus\BoxOffice\Domains\Recovery\Enums\RecoveryOutcome;
use RefactorCircus\BoxOffice\Domains\Recovery\Events\ClaimsReleasedActionEvent;
use RefactorCircus\BoxOffice\Domains\Recovery\Events\ClaimsReleasingActionEvent;
use RefactorCircus\BoxOffice\Domains\Recovery\Events\ClaimsReleasingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Recovery\Exceptions\RecoveryRefusedException;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Support\RecoveryLog;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Release named claims of a terminal payment (AC 59,
 * `box-office:release-claims`), so its payable keys can be paid again (a
 * refunded invoice re-issued, say). All or nothing: every key must be a
 * claim of this payment, or none is released. The payment must be
 * `succeeded`, `canceled` or `failed` (a payment still in flight needs its
 * claims). Applying needs an actor and a reason.
 *
 * A preview releases nothing. Every run writes a `recoveries` row
 * (operation `release_claims`, the keys); a refused apply throws
 * `RecoveryRefusedException`.
 */
final class ReleaseClaimsAction extends Action
{
    /**
     * @throws RecoveryRefusedException
     */
    protected function handle(PaymentModel $payment, ReleaseClaimsData $data): RecoveryReport
    {
        ClaimsReleasingActionEvent::dispatch($payment->public_id, $data->keys, $data->apply);

        try {
            $report = $this->perform($payment, $data);
        } catch (Throwable $exception) {
            ClaimsReleasingFailedActionEvent::dispatch($exception, $payment->public_id, $data->keys, $data->apply);

            throw $exception;
        }

        ClaimsReleasedActionEvent::dispatch($report->recovery);

        return $report;
    }

    private function perform(PaymentModel $payment, ReleaseClaimsData $data): RecoveryReport
    {
        $plan = sprintf('Release the claims [%s] of payment %s.', implode(', ', $data->keys), $payment->public_id);

        if (! $data->apply) {
            return new RecoveryReport($this->log($payment, $data, RecoveryOutcome::Previewed), $plan, $this->refusals($payment, $data));
        }

        $report = Tables::db()->transaction(function () use ($payment, $data, $plan): ?RecoveryReport {
            if ($payment->customer_id !== null) {
                CustomerModel::query()->whereKey($payment->customer_id)->lockForUpdate()->first();
            }

            $locked = PaymentModel::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($this->refusals($locked, $data) !== []) {
                return null;
            }

            $previous = self::state($locked);

            ClaimModel::query()->where('payment_id', $locked->id)->whereIn('payable_key', $data->keys)->delete();

            return new RecoveryReport($this->log($locked, $data, RecoveryOutcome::Applied, $previous), $plan);
        });

        if ($report === null) {
            $payment->refresh();

            throw new RecoveryRefusedException(new RecoveryReport($this->log($payment, $data, RecoveryOutcome::Refused), $plan, $this->refusals($payment, $data)));
        }

        return $report;
    }

    /**
     * @return list<string>
     */
    private function refusals(PaymentModel $payment, ReleaseClaimsData $data): array
    {
        $refusals = [];

        if (! $payment->status->isTerminal()) {
            $refusals[] = sprintf('Payment %s is [%s]; only a succeeded, canceled or failed payment\'s claims are released.', $payment->public_id, $payment->status->value);
        }

        if ($data->keys === []) {
            $refusals[] = 'Name the claims to release with --key.';
        }

        $held = self::claims($payment);
        $missing = array_values(array_diff($data->keys, $held));

        if ($missing !== []) {
            $refusals[] = sprintf('Payment %s holds no claim on [%s]; nothing is released.', $payment->public_id, implode(', ', $missing));
        }

        if (trim((string) $data->actor) === '') {
            $refusals[] = 'Applying needs --actor.';
        }

        if (trim((string) $data->reason) === '') {
            $refusals[] = 'Applying needs --reason.';
        }

        return $refusals;
    }

    /**
     * @return list<string>
     */
    private static function claims(PaymentModel $payment): array
    {
        return array_values(array_map(strval(...), ClaimModel::query()->where('payment_id', $payment->id)->orderBy('id')->pluck('payable_key')->all()));
    }

    /**
     * @param  array<string, mixed>|null  $previous
     */
    private function log(PaymentModel $payment, ReleaseClaimsData $data, RecoveryOutcome $outcome, ?array $previous = null): RecoveryModel
    {
        return RecoveryLog::write(
            $payment,
            'payment',
            $payment->public_id,
            'release_claims',
            $data->actor,
            $data->reason,
            $previous ?? self::state($payment),
            null,
            $outcome,
            $data->keys,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function state(PaymentModel $payment): array
    {
        return [
            'status' => $payment->status->value,
            'claims' => self::claims($payment),
            'updated_at' => $payment->updated_at?->toIso8601String(),
        ];
    }
}
