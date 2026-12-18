<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support;

use Closure;
use Illuminate\Database\Connection;

/**
 * Work that must wait for the package's outermost open transaction to
 * commit, such as announcing a payment's outcome or queueing a follow-up.
 * It runs at once when no transaction is open, and never when the
 * transaction rolls back.
 */
final class Transactions
{
    /**
     * @param  Closure(): void  $callback
     */
    public static function afterCommit(Closure $callback): void
    {
        $connection = Tables::db();

        if ($connection instanceof Connection) {
            $connection->afterCommit($callback);

            return;
        }

        $callback();
    }
}
