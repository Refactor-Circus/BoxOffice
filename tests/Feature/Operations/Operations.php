<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Feature\Operations;

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;
use Symfony\Component\HttpFoundation\Response;
use Workbench\App\Models\User;

/**
 * The operation tests' helpers: payments made over HTTP, and the capture,
 * cancel and refund routes called with a fresh `Idempotency-Key` unless one
 * is given.
 */
final class Operations
{
    /**
     * A payment authorised for manual capture (`requires_capture`).
     *
     * @param  list<string>  $invoices
     */
    public static function authorised(User $payer, array $invoices = ['INV-1']): PaymentModel
    {
        return self::pay($payer, $invoices, 'manual');
    }

    /**
     * A payment captured at once (`succeeded`).
     *
     * @param  list<string>  $invoices
     */
    public static function paid(User $payer, array $invoices = ['INV-1']): PaymentModel
    {
        return self::pay($payer, $invoices, 'invoice');
    }

    /**
     * @param  array<string, mixed>  $body
     * @return TestResponse<Response>
     */
    public static function capture(User $actor, PaymentModel $payment, array $body = [], ?string $key = null): TestResponse
    {
        return test()->actingAs($actor)->postJson("/box-office/payments/{$payment->public_id}/captures", $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return TestResponse<Response>
     */
    public static function cancel(User $actor, PaymentModel $payment, array $body = [], ?string $key = null): TestResponse
    {
        return test()->actingAs($actor)->postJson("/box-office/payments/{$payment->public_id}/cancel", $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return TestResponse<Response>
     */
    public static function refund(User $actor, PaymentModel $payment, array $body = [], ?string $key = null): TestResponse
    {
        return test()->actingAs($actor)->postJson("/box-office/payments/{$payment->public_id}/refunds", $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    /**
     * An amount as the API takes it.
     *
     * @return array{value: int, currency: string}
     */
    public static function amount(int $value, string $currency = 'USD'): array
    {
        return ['value' => $value, 'currency' => $currency];
    }

    /**
     * @param  list<string>  $invoices
     */
    private static function pay(User $payer, array $invoices, string $type): PaymentModel
    {
        $id = test()->actingAs($payer)
            ->postJson('/box-office/payments', Payments::body($invoices, type: $type), ['Idempotency-Key' => (string) Str::uuid()])
            ->assertCreated()
            ->json('data.id');

        return PaymentModel::query()->where('public_id', $id)->firstOrFail();
    }
}
