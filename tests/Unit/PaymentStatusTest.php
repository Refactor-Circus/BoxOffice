<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;

it('allows exactly the declared transitions', function (PaymentStatus $from, array $to): void {
    $allowed = array_values(array_filter(PaymentStatus::cases(), fn (PaymentStatus $status): bool => $from->canTransitionTo($status)));

    expect(array_map(fn (PaymentStatus $status): string => $status->value, $allowed))->toEqualCanonicalizing($to)
        ->and(array_map(fn (PaymentStatus $status): string => $status->value, $from->transitions()))->toEqualCanonicalizing($to);
})->with([
    'a session waiting for the shopper' => [PaymentStatus::RequiresPaymentMethod, ['requires_action', 'processing', 'requires_capture', 'succeeded', 'canceled', 'failed', 'unknown']],
    'waiting on 3-D Secure' => [PaymentStatus::RequiresAction, ['processing', 'requires_capture', 'succeeded', 'canceled', 'failed', 'unknown']],
    'with the gateway' => [PaymentStatus::Processing, ['requires_action', 'requires_capture', 'succeeded', 'canceled', 'failed', 'unknown']],
    'funds held' => [PaymentStatus::RequiresCapture, ['succeeded', 'canceled', 'failed']],
    'outcome unknown' => [PaymentStatus::Unknown, ['requires_action', 'processing', 'requires_capture', 'succeeded', 'canceled', 'failed']],
    'succeeded' => [PaymentStatus::Succeeded, []],
    'canceled' => [PaymentStatus::Canceled, []],
    'failed' => [PaymentStatus::Failed, []],
]);

it('never moves a payment to the state it is in', function (PaymentStatus $status): void {
    expect($status->canTransitionTo($status))->toBeFalse();
})->with(PaymentStatus::cases());

it('never moves a held authorisation to unknown', function (): void {
    expect(PaymentStatus::RequiresCapture->canTransitionTo(PaymentStatus::Unknown))->toBeFalse();
});

it('knows the terminal and the secured states', function (): void {
    $terminal = array_filter(PaymentStatus::cases(), fn (PaymentStatus $status): bool => $status->isTerminal());
    $secured = array_filter(PaymentStatus::cases(), fn (PaymentStatus $status): bool => $status->isSecured());

    expect(array_values($terminal))->toBe([PaymentStatus::Succeeded, PaymentStatus::Canceled, PaymentStatus::Failed])
        ->and(array_values($secured))->toBe([PaymentStatus::RequiresCapture, PaymentStatus::Succeeded]);
});

it('spells the statuses as the spec does', function (): void {
    expect(array_map(fn (PaymentStatus $status): string => $status->value, PaymentStatus::cases()))
        ->toBe(['requires_payment_method', 'requires_action', 'processing', 'requires_capture', 'succeeded', 'canceled', 'failed', 'unknown']);
});
