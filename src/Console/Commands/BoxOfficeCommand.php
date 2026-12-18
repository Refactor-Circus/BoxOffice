<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Console\Commands;

use Illuminate\Console\Command;

class BoxOfficeCommand extends Command
{
    /**
     * The command signature.
     */
    protected $signature = 'box-office:placeholder';

    /**
     * The command description.
     */
    protected $description = 'Placeholder Artisan command shipped by the package box-office.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->line('BoxOffice placeholder command executed.');

        return self::SUCCESS;
    }
}
