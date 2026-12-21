<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Support;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\RecoveryData;

/**
 * The evidence gate of `box-office:recover --apply` (AC 58, D-15). Every
 * reason a recovery may not be applied, whether or not this run applies,
 * so a preview lists everything an apply would still need:
 *
 * - the record is not in a state recoveries handle;
 * - not exactly one of `--confirmed-absent` / `--confirmed-present`;
 * - to apply: `--actor`, `--evidence`, `--workers-stopped`, and
 *   `--expected-state` equal to the record's state;
 * - to apply: nothing changed it in the last
 *   `box-office.recovery.quiet_minutes` (15).
 */
final readonly class RecoveryGuard
{
    public function __construct(private Repository $config) {}

    /**
     * @param  list<string>  $recoverable  the states this kind of record may be recovered from
     * @return list<string>
     */
    public function refusals(RecoveryData $data, string $kind, string $state, array $recoverable, ?CarbonInterface $lastChange): array
    {
        $refusals = [];

        if (! in_array($state, $recoverable, true)) {
            $refusals[] = sprintf('A %s in [%s] cannot be recovered; only from [%s].', $kind, $state, implode(', ', $recoverable));
        }

        if ($data->confirmation() === null) {
            $refusals[] = 'Give exactly one of --confirmed-absent or --confirmed-present.';
        }

        if ($data->expectedState !== null && $data->expectedState !== $state) {
            $refusals[] = sprintf('The %s is [%s], not the expected [%s].', $kind, $state, $data->expectedState);
        }

        if (trim((string) $data->actor) === '') {
            $refusals[] = 'Applying needs --actor.';
        }

        if (trim((string) $data->evidence) === '') {
            $refusals[] = 'Applying needs --evidence.';
        }

        if ($data->expectedState === null) {
            $refusals[] = 'Applying needs --expected-state.';
        }

        if (! $data->workersStopped) {
            $refusals[] = 'Applying needs --workers-stopped: stop the queue workers first.';
        }

        $quietSince = Carbon::now()->subMinutes($this->quietMinutes());

        if ($lastChange !== null && $lastChange->greaterThan($quietSince)) {
            $refusals[] = sprintf('The %s changed at %s; wait until %d minutes have passed without a change.', $kind, $lastChange->toIso8601String(), $this->quietMinutes());
        }

        return $refusals;
    }

    private function quietMinutes(): int
    {
        $minutes = $this->config->get('box-office.recovery.quiet_minutes', 15);

        return is_numeric($minutes) ? max(0, (int) $minutes) : 15;
    }
}
