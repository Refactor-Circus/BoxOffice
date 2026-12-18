<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\ClaimModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Actions\ReleaseClaimsAction;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\RecoveryReport;
use RefactorCircus\BoxOffice\Domains\Recovery\Data\ReleaseClaimsData;
use RefactorCircus\BoxOffice\Domains\Recovery\Enums\RecoveryOutcome;
use RefactorCircus\BoxOffice\Domains\Recovery\Exceptions\RecoveryRefusedException;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;

/**
 * A payment holding claims on INV-1 and INV-2.
 */
function claimingPayment(PaymentStatus $status = PaymentStatus::Succeeded): PaymentModel
{
    $payment = PaymentModel::factory()->status($status)->create();

    foreach (['INV-1', 'INV-2'] as $key) {
        ClaimModel::factory()->create(['payment_id' => $payment->id, 'payable_key' => $key]);
    }

    return $payment;
}

/**
 * @return list<string>
 */
function heldClaims(PaymentModel $payment): array
{
    return ClaimModel::query()->where('payment_id', $payment->id)->orderBy('payable_key')->pluck('payable_key')->all();
}

/**
 * @param  array<string, mixed>  $input
 */
function releaseClaims(PaymentModel $payment, array $input): RecoveryReport
{
    return app(ReleaseClaimsAction::class)->execute($payment, ReleaseClaimsData::from($input));
}

it('previews a release without releasing anything', function (): void {
    $payment = claimingPayment();

    $report = releaseClaims($payment, ['keys' => ['INV-1'], 'actor' => 'ops', 'reason' => 'Re-issued.']);

    expect(heldClaims($payment))->toBe(['INV-1', 'INV-2'])
        ->and($report->outcome())->toBe(RecoveryOutcome::Previewed)
        ->and($report->refusals)->toBe([])
        ->and($report->recovery->keys)->toBe(['INV-1']);
});

it('releases the named claims of a terminal payment, with a recoveries row', function (): void {
    $payment = claimingPayment();

    $report = releaseClaims($payment, ['keys' => ['INV-1'], 'actor' => 'ops@example.com', 'reason' => 'Invoice re-issued after refund.', 'apply' => true]);

    expect(heldClaims($payment))->toBe(['INV-2'])
        ->and($report->outcome())->toBe(RecoveryOutcome::Applied)
        ->and($report->recovery->operation)->toBe('release_claims')
        ->and($report->recovery->evidence)->toBe('Invoice re-issued after refund.')
        ->and($report->recovery->previous_state['claims'] ?? null)->toBe(['INV-1', 'INV-2']);
});

it('releases nothing unless every condition holds', function (PaymentStatus $status, array $input, string $reason): void {
    $payment = claimingPayment($status);

    expect(fn (): mixed => releaseClaims($payment, ['keys' => ['INV-1'], 'actor' => 'ops', 'reason' => 'Re-issued.', 'apply' => true, ...$input]))
        ->toThrow(RecoveryRefusedException::class, $reason);

    expect(heldClaims($payment))->toBe(['INV-1', 'INV-2'])
        ->and(RecoveryModel::query()->sole()->outcome)->toBe('refused');
})->with([
    'a payment in flight' => [PaymentStatus::Processing, [], 'only a succeeded, canceled or failed payment'],
    'a key it does not hold' => [PaymentStatus::Succeeded, ['keys' => ['INV-1', 'INV-9']], 'holds no claim on [INV-9]'],
    'no keys' => [PaymentStatus::Succeeded, ['keys' => []], 'Name the claims to release with --key.'],
    'no actor' => [PaymentStatus::Succeeded, ['actor' => null], 'Applying needs --actor.'],
    'no reason' => [PaymentStatus::Succeeded, ['reason' => null], 'Applying needs --reason.'],
]);
