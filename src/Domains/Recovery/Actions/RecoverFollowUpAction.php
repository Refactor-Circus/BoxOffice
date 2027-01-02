<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Actions;

use RefactorCircus\BoxOffice\Domains\FollowUp\Actions\RecordFollowUpOutcomeAction;
use RefactorCircus\BoxOffice\Domains\FollowUp\Data\FollowUpOutcome;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\FollowUp\Services\FollowUps;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\RecoveryData;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\RecoveryReport;
use RefactorCircus\BoxOffice\Domains\Recovery\Enums\RecoveryOutcome;
use RefactorCircus\BoxOffice\Domains\Recovery\Events\FollowUpRecoveredActionEvent;
use RefactorCircus\BoxOffice\Domains\Recovery\Events\FollowUpRecoveringActionEvent;
use RefactorCircus\BoxOffice\Domains\Recovery\Events\FollowUpRecoveringFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Recovery\Exceptions\RecoveryRefusedException;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Support\GatewayView;
use RefactorCircus\BoxOffice\Domains\Recovery\Support\RecoveryGuard;
use RefactorCircus\BoxOffice\Domains\Recovery\Support\RecoveryLog;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Settle a follow-up left `unknown` or `failed` on an operator's evidence
 * (AC 58), the only way an uncertain follow-up is ever sent again:
 *
 * - `confirmed_present`: the remote system has it; recorded `delivered`
 *   (with the given receipt);
 * - `confirmed_absent`: it never arrived; back to `pending` with its
 *   attempts reset, and queued for delivery once the recovery commits.
 *
 * Through `RecordFollowUpOutcomeAction`, which clears the old attempt so a
 * late answer from it cannot land. Every run writes a `recoveries` row; a
 * refused apply throws `RecoveryRefusedException`.
 */
final class RecoverFollowUpAction extends Action
{
    public const string ABSENT = 'recovered_absent';

    /**
     * @var list<string>
     */
    public const array RECOVERABLE = ['unknown', 'failed'];

    public function __construct(
        private readonly RecordFollowUpOutcomeAction $recordOutcome,
        private readonly FollowUps $followUps,
        private readonly RecoveryGuard $guard,
        private readonly GatewayView $gatewayView,
    ) {}

    /**
     * @throws RecoveryRefusedException
     */
    protected function handle(FollowUpModel $followUp, RecoveryData $data): RecoveryReport
    {
        $announced = [$followUp->id, $followUp->name, $data->confirmation(), $data->apply];

        FollowUpRecoveringActionEvent::dispatch(...$announced);

        try {
            $report = $this->perform($followUp, $data);
        } catch (Throwable $exception) {
            FollowUpRecoveringFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        FollowUpRecoveredActionEvent::dispatch($report->recovery);

        return $report;
    }

    private function perform(FollowUpModel $followUp, RecoveryData $data): RecoveryReport
    {
        $view = $this->gatewayView->of($followUp->payment);
        $plan = $this->plan($followUp, $data);

        if (! $data->apply) {
            return new RecoveryReport($this->log($followUp, $data, $view, RecoveryOutcome::Previewed), $plan, $this->refusals($followUp, $data), $view);
        }

        $report = Tables::db()->transaction(function () use ($followUp, $data, $view, $plan): ?RecoveryReport {
            $locked = FollowUpModel::query()->whereKey($followUp->id)->lockForUpdate()->firstOrFail();

            if ($this->refusals($locked, $data) !== []) {
                return null;
            }

            $previous = self::state($locked);
            $absent = $data->confirmation() === 'absent';
            $recorded = $this->recordOutcome->execute($locked, $absent ? FollowUpOutcome::retryable(self::ABSENT) : FollowUpOutcome::delivered($data->remoteReference));
            $applied = $recorded->wasChanged();

            if ($applied && $absent) {
                $this->followUps->dispatchAfterCommit([$recorded->id]);
            }

            $outcome = $applied ? RecoveryOutcome::Applied : RecoveryOutcome::NotApplied;

            return new RecoveryReport($this->log($recorded, $data, $view, $outcome, $previous), $plan, [], $view);
        });

        $followUp->refresh();

        if ($report === null) {
            $refused = new RecoveryReport($this->log($followUp, $data, $view, RecoveryOutcome::Refused), $plan, $this->refusals($followUp, $data), $view);

            throw new RecoveryRefusedException($refused);
        }

        return $report;
    }

    /**
     * @return list<string>
     */
    private function refusals(FollowUpModel $followUp, RecoveryData $data): array
    {
        return $this->guard->refusals($data, 'follow-up', $followUp->state->value, self::RECOVERABLE, $followUp->updated_at);
    }

    private function plan(FollowUpModel $followUp, RecoveryData $data): string
    {
        return match ($data->confirmation()) {
            'absent' => sprintf('Deliver follow-up [%s] of payment %s again: back to pending with no attempts counted.', $followUp->name, $followUp->payment->public_id),
            'present' => sprintf('Record follow-up [%s] of payment %s as delivered.', $followUp->name, $followUp->payment->public_id),
            default => sprintf('Nothing until the remote system is confirmed to hold (or not hold) follow-up [%s].', $followUp->name),
        };
    }

    /**
     * @param  array<string, mixed>|null  $view
     * @param  array<string, mixed>|null  $previous
     */
    private function log(FollowUpModel $followUp, RecoveryData $data, ?array $view, RecoveryOutcome $outcome, ?array $previous = null): RecoveryModel
    {
        return RecoveryLog::write(
            $followUp->payment,
            'follow_up',
            self::reference($followUp),
            'follow_up.'.($data->confirmation() ?? 'unconfirmed'),
            $data->actor,
            $data->evidence,
            $previous ?? self::state($followUp),
            $view,
            $outcome,
        );
    }

    /**
     * How a follow-up is named on the command line and in `recoveries`:
     * its payment's public id and its name, `pay_...:receipt`.
     */
    public static function reference(FollowUpModel $followUp): string
    {
        return $followUp->payment->public_id.':'.$followUp->name;
    }

    /**
     * @return array<string, mixed>
     */
    private static function state(FollowUpModel $followUp): array
    {
        return [
            'state' => $followUp->state->value,
            'attempts' => $followUp->attempts,
            'error_code' => $followUp->error_code,
            'receipt' => $followUp->receipt,
            'reconciliation' => $followUp->reconciliation?->value,
            'updated_at' => $followUp->updated_at?->toIso8601String(),
        ];
    }
}
