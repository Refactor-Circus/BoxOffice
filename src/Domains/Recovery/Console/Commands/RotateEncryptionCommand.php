<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use RefactorCircus\BoxOffice\Domains\Recovery\Actions\RotateEncryptionAction;

/**
 * Re-encrypt every BoxOffice encrypted column under the current key and
 * recompute the token blind indexes (AC 12). Run it after setting a new
 * `box-office.encryption.key` with the old one in `previous_keys`; it is
 * idempotent and resumes where an interrupted run stopped. Once it
 * finishes, the old key may leave `previous_keys`.
 */
final class RotateEncryptionCommand extends Command
{
    protected $signature = 'box-office:encryption:rotate
        {--chunk=500 : Rows re-encrypted per transaction}';

    protected $description = 'Re-encrypt BoxOffice columns under the current key and recompute blind indexes';

    public function handle(RotateEncryptionAction $rotate): int
    {
        $chunk = $this->option('chunk');

        if (! is_numeric($chunk) || (int) $chunk < 1) {
            $this->components->error('--chunk must be a positive number.');

            return self::INVALID;
        }

        try {
            $counts = $rotate->execute((int) $chunk);
        } catch (DecryptException) {
            $this->components->error('A value could not be read with the current or any previous key. Add the key it was written under to box-office.encryption.previous_keys and run again; finished chunks are kept.');

            return self::FAILURE;
        }

        foreach ($counts as $key => $count) {
            $this->components->twoColumnDetail($key, (string) $count);
        }

        $this->components->info('Every encrypted column is now under the current key.');

        return self::SUCCESS;
    }
}
