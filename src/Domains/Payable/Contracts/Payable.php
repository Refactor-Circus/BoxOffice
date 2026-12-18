<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payable\Contracts;

use RefactorCircus\BoxOffice\Domains\Payable\Data\PreparedPayable;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentLineModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;

/**
 * Something the host lets payers pay for, registered by type name in
 * `box-office.payables` (D-2): an invoice, a quote, a cart. It validates
 * and prices the selection, names its claim keys (each line's key), and
 * reacts when a payment is reserved, secured, captured, failed, cancelled
 * or refunded.
 *
 * Every hook but `prepare()` runs inside the recording transaction, after
 * the payment's row is locked. Hooks must not call the gateway or any other
 * remote system: register a follow-up for that. A hook that throws rolls
 * the transition back.
 */
interface Payable
{
    /**
     * Validation rules for this type's `payable` input, keyed inside it
     * (`['invoices' => ['required', 'array'], 'invoices.*' => ['string']]`).
     *
     * @return array<string, mixed>
     */
    public static function rules(): array;

    /**
     * Price the payer's selection: its lines (each line's key is claimed),
     * the total in the payable's currency, the claim scope, and optionally a
     * forced capture method, the allowed method types, level 2/3 data, a
     * display name and a merchant reference. Throw a field-keyed
     * `ValidationException` to refuse the selection.
     *
     * @param  array<array-key, mixed>  $input  the validated `payable` input
     */
    public function prepare(Payer $payer, array $input): PreparedPayable;

    /**
     * The payment, its lines and claims were just inserted.
     */
    public function reserve(PaymentModel $payment, PreparedPayable $prepared): void;

    /**
     * Once, when the funds are first held (`requires_capture`) or taken
     * (`succeeded`): place the order.
     */
    public function secured(PaymentModel $payment): void;

    /**
     * When a manually captured payment reaches `succeeded`.
     */
    public function captured(PaymentModel $payment): void;

    /**
     * The payment failed; its claims are already released.
     */
    public function fail(PaymentModel $payment): void;

    /**
     * The payment was cancelled (voided, or its session expired); its claims
     * are already released.
     */
    public function cancel(PaymentModel $payment): void;

    public function refunded(PaymentModel $payment, RefundModel $refund): void;

    /**
     * The message, under `payable`, when another payment holds a claim on
     * one of the lines.
     */
    public function claimConflictMessage(): string;

    /**
     * A line as resources and receipts show it.
     *
     * @return array<string, mixed>
     */
    public function present(PaymentLineModel $line): array;
}
