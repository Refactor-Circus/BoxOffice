<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Support;

use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Enums\RecoveryOutcome;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\BoxOffice\Support\Tables;

/**
 * Writes the append-only `recoveries` row every recovery run leaves
 * (preview, refusal or apply), inside the caller's transaction when one is
 * open (as a savepoint), else in its own.
 */
final class RecoveryLog
{
    /**
     * @param  array<string, mixed>  $previousState
     * @param  array<string, mixed>|null  $gatewayView
     * @param  list<string>|null  $keys
     */
    public static function write(
        PaymentModel $payment,
        string $subjectType,
        string $subjectId,
        string $operation,
        ?string $actor,
        ?string $evidence,
        array $previousState,
        ?array $gatewayView,
        RecoveryOutcome $outcome,
        ?array $keys = null,
    ): RecoveryModel {
        return Tables::db()->transaction(static fn (): RecoveryModel => RecoveryModel::query()->create([
            'payment_id' => $payment->id,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'operation' => $operation,
            'actor' => trim((string) $actor),
            'evidence' => trim((string) $evidence),
            'previous_state' => $previousState,
            'gateway_view' => $gatewayView,
            'outcome' => $outcome->value,
            'keys' => $keys,
        ]));
    }
}
