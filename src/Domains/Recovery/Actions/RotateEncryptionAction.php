<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Actions;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use RefactorCircus\BoxOffice\Domains\Recovery\Events\EncryptionRotatedActionEvent;
use RefactorCircus\BoxOffice\Domains\Recovery\Events\EncryptionRotatingActionEvent;
use RefactorCircus\BoxOffice\Domains\Recovery\Events\EncryptionRotatingFailedActionEvent;
use RefactorCircus\BoxOffice\Support\Encryption\KeyRing;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Re-encrypt every encrypted column under the current key and recompute
 * the blind indexes (AC 12, `box-office:encryption:rotate`), after
 * `box-office.encryption.key` changed and the old key moved to
 * `previous_keys`:
 *
 * - `methods.token`, `network_transaction_reference`, `billing_address`;
 * - `payments.next_action`, `encrypted_context`;
 * - `method_setups.next_action`, `encrypted_context`;
 * - `idempotency_keys.response_body`;
 * - `gateway_events.payload`;
 * - `methods.token_hash` (HMAC of the token under the index key, which
 *   follows the encryption key unless `encryption.index_key` is set), and
 *   with it every `consents.token_hash` that named the method's old hash.
 *
 * Rows are read in chunks of `$chunk` ids; each chunk is locked, rewritten
 * through the query builder (no model events, `updated_at` untouched, so
 * the recovery quiet period and the follow-up dispatch see no change) and
 * committed on its own. A value already under the current key is left
 * alone, so the rotation is idempotent and resumes where it stopped. A
 * value no key on the ring can read stops it with a `DecryptException`:
 * put the key it was written under back in `previous_keys` and run again.
 *
 * Consents are append-only; their `token_hash` is an index of the method's
 * token, not part of the consent, so it follows the method's. A consent
 * whose method is gone (hard-deleted) keeps its old hash, which no longer
 * finds anything.
 *
 * Returns how many rows changed, by table key, plus `token_hashes` and
 * `consents`.
 */
final class RotateEncryptionAction extends Action
{
    /**
     * The encrypted columns, by table key.
     *
     * @var array<string, list<string>>
     */
    public const array COLUMNS = [
        'methods' => ['token', 'network_transaction_reference', 'billing_address'],
        'payments' => ['next_action', 'encrypted_context'],
        'method_setups' => ['next_action', 'encrypted_context'],
        'idempotency_keys' => ['response_body'],
        'gateway_events' => ['payload'],
    ];

    public function __construct(private readonly KeyRing $keys) {}

    /**
     * @return array<string, int>
     *
     * @throws DecryptException
     */
    protected function handle(int $chunk = 500): array
    {
        $chunk = max(1, $chunk);

        EncryptionRotatingActionEvent::dispatch($chunk);

        try {
            $counts = $this->perform($chunk);
        } catch (Throwable $exception) {
            EncryptionRotatingFailedActionEvent::dispatch($exception, $chunk);

            throw $exception;
        }

        EncryptionRotatedActionEvent::dispatch($counts);

        return $counts;
    }

    /**
     * @return array<string, int>
     */
    private function perform(int $chunk): array
    {
        $counts = array_fill_keys([...array_keys(self::COLUMNS), 'token_hashes', 'consents'], 0);

        foreach (self::COLUMNS as $table => $columns) {
            self::table($table)
                ->select('id')
                ->where(static function (Builder $query) use ($columns): void {
                    foreach ($columns as $column) {
                        $query->orWhereNotNull($column);
                    }
                })
                ->chunkById($chunk, function (Collection $rows) use ($table, $columns, &$counts): void {
                    $ids = $rows->map(static fn (object $row): int => (int) ((array) $row)['id'])->all();

                    foreach ($this->rotate($table, $columns, $ids) as $key => $count) {
                        $counts[$key] += $count;
                    }
                });
        }

        return $counts;
    }

    /**
     * Rotate one chunk, locked, in its own transaction.
     *
     * @param  list<string>  $columns
     * @param  array<int, int>  $ids
     * @return array<string, int>
     */
    private function rotate(string $table, array $columns, array $ids): array
    {
        return Tables::db()->transaction(function () use ($table, $columns, $ids): array {
            $counts = [$table => 0, 'token_hashes' => 0, 'consents' => 0];
            $select = $table === 'methods' ? ['id', 'token_hash', ...$columns] : ['id', ...$columns];

            foreach (self::table($table)->whereIn('id', $ids)->lockForUpdate()->get($select) as $row) {
                $row = (array) $row;
                $changes = $this->reencrypt($row, $columns);

                if ($table === 'methods') {
                    $hashes = $this->rehash($row, $changes);
                    $counts['token_hashes'] += $hashes['token_hashes'];
                    $counts['consents'] += $hashes['consents'];
                }

                if ($changes !== []) {
                    self::table($table)->where('id', $row['id'])->update($changes);
                    $counts[$table]++;
                }
            }

            return $counts;
        });
    }

    /**
     * The row's encrypted values not yet under the current key, re-encrypted.
     *
     * @param  array<string, mixed>  $row
     * @param  list<string>  $columns
     * @return array<string, string>
     */
    private function reencrypt(array $row, array $columns): array
    {
        $changes = [];

        foreach ($columns as $column) {
            $value = $row[$column] ?? null;

            if (is_string($value) && ! $this->keys->isCurrent($value)) {
                $changes[$column] = $this->keys->reencrypt($value);
            }
        }

        return $changes;
    }

    /**
     * Recompute a method's token hash under the current index key; when it
     * changes, add it to the row's changes and move the consents that named
     * the old one.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $changes
     * @return array{token_hashes: int, consents: int}
     */
    private function rehash(array $row, array &$changes): array
    {
        $token = $changes['token'] ?? $row['token'] ?? null;
        $old = $row['token_hash'] ?? null;

        if (! is_string($token)) {
            return ['token_hashes' => 0, 'consents' => 0];
        }

        $hash = $this->keys->blindIndex()->hash($this->keys->encrypter()->decryptString($token));

        if ($hash === $old) {
            return ['token_hashes' => 0, 'consents' => 0];
        }

        $changes['token_hash'] = $hash;
        $consents = is_string($old) ? self::table('consents')->where('token_hash', $old)->update(['token_hash' => $hash]) : 0;

        return ['token_hashes' => 1, 'consents' => $consents];
    }

    private static function table(string $key): Builder
    {
        return Tables::db()->table(Tables::name($key));
    }
}
