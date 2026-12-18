<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Actions\RecoverFollowUpAction;
use RefactorCircus\BoxOffice\Domains\Recovery\Actions\RecoverOperationAction;
use RefactorCircus\BoxOffice\Domains\Recovery\Actions\RecoverPaymentAction;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\RecoveryData;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\RecoveryReport;
use RefactorCircus\BoxOffice\Domains\Recovery\Exceptions\RecoveryRefusedException;

/**
 * Settle a stuck payment, follow-up, capture or refund on evidence
 * (AC 58, D-15). A preview by default: it shows the record, the gateway's
 * view (when the driver can look payments up), what applying does and why
 * it would be refused. `--apply` needs `--actor`, `--evidence`,
 * `--expected-state`, `--workers-stopped`, exactly one of
 * `--confirmed-absent` / `--confirmed-present`, and the record unchanged
 * for `box-office.recovery.quiet_minutes`. Every run is recorded in
 * `recoveries`; no gateway method that changes anything is called.
 */
final class RecoverCommand extends Command
{
    /**
     * @var list<string>
     */
    public const array KINDS = ['payment', 'follow-up', 'capture', 'refund'];

    protected $signature = 'box-office:recover
        {kind : payment, follow-up, capture or refund}
        {reference : The public id (pay_..., cap_..., re_...); for a follow-up, pay_...:name}
        {--apply : Apply the recovery (a preview without it)}
        {--actor= : Who applies it}
        {--evidence= : What was checked (gateway dashboard, remote system, ...)}
        {--expected-state= : The state the record must be in}
        {--workers-stopped : The queue workers are stopped}
        {--confirmed-absent : The gateway or remote system does not hold it}
        {--confirmed-present : The gateway or remote system holds it}
        {--remote-reference= : The gateway reference (or follow-up receipt) to record when present}';

    protected $description = 'Preview or apply an evidence-based recovery of a BoxOffice record';

    public function handle(RecoverPaymentAction $recoverPayment, RecoverFollowUpAction $recoverFollowUp, RecoverOperationAction $recoverOperation): int
    {
        $kind = $this->text('kind');
        $reference = $this->text('reference');

        if (! in_array($kind, self::KINDS, true)) {
            $this->components->error(sprintf('Unknown kind [%s]; use one of %s.', $kind, implode(', ', self::KINDS)));

            return self::INVALID;
        }

        $subject = $this->subject($kind, $reference);

        if ($subject === null) {
            $this->components->error(sprintf('No %s [%s].', $kind, $reference));

            return self::FAILURE;
        }

        try {
            $data = RecoveryData::from([
                'apply' => (bool) $this->option('apply'),
                'actor' => $this->option('actor'),
                'evidence' => $this->option('evidence'),
                'expected_state' => $this->option('expected-state'),
                'workers_stopped' => (bool) $this->option('workers-stopped'),
                'confirmed_absent' => (bool) $this->option('confirmed-absent'),
                'confirmed_present' => (bool) $this->option('confirmed-present'),
                'remote_reference' => $this->option('remote-reference'),
            ]);

            $report = match (true) {
                $subject instanceof PaymentModel => $recoverPayment->execute($subject, $data),
                $subject instanceof FollowUpModel => $recoverFollowUp->execute($subject, $data),
                default => $recoverOperation->execute($subject, $data),
            };
        } catch (ValidationException $exception) {
            $this->components->error(implode(' ', $exception->validator->errors()->all()));

            return self::INVALID;
        } catch (RecoveryRefusedException $exception) {
            $this->show($exception->report);
            $this->components->error('Refused: '.implode(' ', $exception->report->refusals));
            $this->line(sprintf('Nothing was applied (recorded as recovery #%d).', $exception->report->recovery->id));

            return self::FAILURE;
        }

        $this->show($report);

        if (! $data->apply) {
            foreach ($report->refusals as $refusal) {
                $this->components->warn('Apply would be refused: '.$refusal);
            }

            $this->line(sprintf('Preview only: nothing was applied (recorded as recovery #%d).', $report->recovery->id));

            return self::SUCCESS;
        }

        $this->line(sprintf('Recovery #%d: %s.', $report->recovery->id, $report->recovery->outcome));

        return self::SUCCESS;
    }

    private function subject(string $kind, string $reference): PaymentModel|FollowUpModel|CaptureModel|RefundModel|null
    {
        return match ($kind) {
            'payment' => PaymentModel::query()->where('public_id', $reference)->first(),
            'capture' => CaptureModel::query()->where('public_id', $reference)->first(),
            'refund' => RefundModel::query()->where('public_id', $reference)->first(),
            default => $this->followUp($reference),
        };
    }

    /**
     * A follow-up by `pay_...:name`.
     */
    private function followUp(string $reference): ?FollowUpModel
    {
        [$paymentId, $name] = array_pad(explode(':', $reference, 2), 2, '');
        $payment = PaymentModel::query()->where('public_id', $paymentId)->first();

        return $payment === null || $name === '' ? null : FollowUpModel::query()->where('payment_id', $payment->id)->where('name', $name)->first();
    }

    private function show(RecoveryReport $report): void
    {
        $recovery = $report->recovery;

        $this->components->twoColumnDetail('Subject', $recovery->subject_type.' '.$recovery->subject_id);
        $this->components->twoColumnDetail('Payment', $recovery->payment->public_id);

        foreach ($recovery->previous_state as $key => $value) {
            $this->components->twoColumnDetail('  '.$key, is_scalar($value) ? (string) $value : '-');
        }

        if ($report->gatewayView === null) {
            $this->components->twoColumnDetail('Gateway view', 'not available (the driver cannot look payments up)');
        } else {
            foreach ($report->gatewayView as $key => $value) {
                $this->components->twoColumnDetail('Gateway '.$key, is_scalar($value) ? (string) $value : '-');
            }
        }

        $this->components->twoColumnDetail('Plan', $report->plan);
    }

    private function text(string $argument): string
    {
        $value = $this->argument($argument);

        return is_string($value) ? $value : '';
    }
}
