<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Actions\ReleaseClaimsAction;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\ReleaseClaimsData;
use RefactorCircus\BoxOffice\Domains\Recovery\Exceptions\RecoveryRefusedException;

/**
 * Release named claims of a terminal payment (AC 59), all or nothing, so
 * the payable keys can be paid again. A preview without `--apply`; applying
 * needs `--actor` and `--reason`. Every run is recorded in `recoveries`.
 */
final class ReleaseClaimsCommand extends Command
{
    protected $signature = 'box-office:release-claims
        {payment : The payment\'s public id (pay_...)}
        {--key=* : A payable key whose claim to release (repeat for several)}
        {--reason= : Why the claims are released}
        {--actor= : Who releases them}
        {--apply : Release them (a preview without it)}';

    protected $description = 'Preview or release claims of a terminal BoxOffice payment';

    public function handle(ReleaseClaimsAction $release): int
    {
        $payment = PaymentModel::query()->where('public_id', $this->text('payment'))->first();

        if (! $payment instanceof PaymentModel) {
            $this->components->error(sprintf('No payment [%s].', $this->text('payment')));

            return self::FAILURE;
        }

        try {
            $report = $release->execute($payment, ReleaseClaimsData::from([
                'keys' => array_values((array) $this->option('key')),
                'reason' => $this->option('reason'),
                'actor' => $this->option('actor'),
                'apply' => (bool) $this->option('apply'),
            ]));
        } catch (ValidationException $exception) {
            $this->components->error(implode(' ', $exception->validator->errors()->all()));

            return self::INVALID;
        } catch (RecoveryRefusedException $exception) {
            $this->components->error('Refused: '.implode(' ', $exception->report->refusals));
            $this->line(sprintf('Nothing was released (recorded as recovery #%d).', $exception->report->recovery->id));

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Payment', $payment->public_id.' ('.$payment->status->value.')');
        $this->components->twoColumnDetail('Plan', $report->plan);

        if ($this->option('apply') !== true) {
            foreach ($report->refusals as $refusal) {
                $this->components->warn('Apply would be refused: '.$refusal);
            }

            $this->line(sprintf('Preview only: nothing was released (recorded as recovery #%d).', $report->recovery->id));

            return self::SUCCESS;
        }

        $this->line(sprintf('Released (recovery #%d).', $report->recovery->id));

        return self::SUCCESS;
    }

    private function text(string $argument): string
    {
        $value = $this->argument($argument);

        return is_string($value) ? $value : '';
    }
}
