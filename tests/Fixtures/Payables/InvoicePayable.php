<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Fixtures\Payables;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Payable\Contracts\ListsPayables;
use RefactorCircus\BoxOffice\Domains\Payable\Contracts\Payable;
use RefactorCircus\BoxOffice\Domains\Payable\Data\PayableLine;
use RefactorCircus\BoxOffice\Domains\Payable\Data\PreparedPayable;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureMethod;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentLineModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Support\Money;
use RuntimeException;

/**
 * In-memory invoices, payable in USD: `{"invoices": ["INV-1", "INV-2"]}`.
 * Each invoice is a line claimed by its number. Every hook is logged in
 * `$calls`, and a hook named in `$throwIn` throws.
 */
class InvoicePayable implements ListsPayables, Payable
{
    /**
     * Each hook called, in order: `[hook, payment public id]`.
     *
     * @var list<array{0: string, 1: string}>
     */
    public static array $calls = [];

    /**
     * Hooks that throw.
     *
     * @var list<string>
     */
    public static array $throwIn = [];

    /**
     * The open invoices, by number, in minor units.
     *
     * @var array<string, int>
     */
    public static array $invoices = ['INV-1' => 1250, 'INV-2' => 4000, 'INV-3' => 99];

    /**
     * The merchant reference the payable chooses; null leaves the default
     * (the payment's public id).
     */
    public static ?string $merchantReference = null;

    public static function reset(): void
    {
        self::$calls = [];
        self::$throwIn = [];
        self::$merchantReference = null;
        self::$invoices = ['INV-1' => 1250, 'INV-2' => 4000, 'INV-3' => 99];
    }

    /**
     * @return list<string>
     */
    public static function called(): array
    {
        return array_map(static fn (array $call): string => $call[0], self::$calls);
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'invoices' => ['required', 'array', 'min:1'],
            'invoices.*' => ['required', 'string', 'distinct'],
        ];
    }

    public function currency(): string
    {
        return 'USD';
    }

    public function captureMethod(): ?CaptureMethod
    {
        return null;
    }

    /**
     * @param  array<array-key, mixed>  $input
     */
    public function prepare(Payer $payer, array $input): PreparedPayable
    {
        $lines = [];
        $total = Money::zero($this->currency());
        $numbers = is_array($input['invoices'] ?? null) ? $input['invoices'] : [];

        foreach ($numbers as $number) {
            $amount = is_string($number) ? (static::$invoices[$number] ?? null) : null;

            if (! is_string($number) || $amount === null) {
                throw ValidationException::withMessages(['payable.invoices' => 'An invoice is not open.']);
            }

            $line = new PayableLine($number, Money::of($amount, $this->currency()), 'Invoice '.$number);
            $lines[] = $line;
            $total = $total->add($line->amount);
        }

        return new PreparedPayable($lines, $total, 'Invoices', captureMethod: $this->captureMethod(), merchantReference: static::$merchantReference);
    }

    public function reserve(PaymentModel $payment, PreparedPayable $prepared): void
    {
        $this->log('reserve', $payment);
    }

    public function secured(PaymentModel $payment): void
    {
        $this->log('secured', $payment);
    }

    public function captured(PaymentModel $payment): void
    {
        $this->log('captured', $payment);
    }

    public function fail(PaymentModel $payment): void
    {
        $this->log('fail', $payment);
    }

    public function cancel(PaymentModel $payment): void
    {
        $this->log('cancel', $payment);
    }

    public function refunded(PaymentModel $payment, RefundModel $refund): void
    {
        $this->log('refunded', $payment);
    }

    public function claimConflictMessage(): string
    {
        return 'An invoice is already being paid.';
    }

    /**
     * @return array<string, mixed>
     */
    public function present(PaymentLineModel $line): array
    {
        return ['invoice' => $line->payable_key];
    }

    /**
     * @return LengthAwarePaginator<int, mixed>
     */
    public function list(Payer $payer, string $status, int $page): LengthAwarePaginator
    {
        $items = [];

        foreach (static::$invoices as $number => $amount) {
            $items[] = ['number' => $number, 'amount' => Money::of($amount, $this->currency())->toArray()];
        }

        return new Paginator($items, count($items), 25, $page);
    }

    private function log(string $hook, PaymentModel $payment): void
    {
        self::$calls[] = [$hook, $payment->public_id];

        if (in_array($hook, self::$throwIn, true)) {
            throw new RuntimeException('The payable refused '.$hook.'.');
        }
    }
}
