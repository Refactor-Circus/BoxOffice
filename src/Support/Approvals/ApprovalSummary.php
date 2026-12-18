<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Approvals;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Domains\Payer\Support\PayerTypes;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Currency;

/**
 * What an approval shows its holder (PSD2 dynamic linking): the amount and
 * currency, the payable, the payer and the method, read from the records
 * once when the parameters are built, then formatted from the parameters
 * alone, so the summary bound into the approval never changes between the
 * call that asks and the call that answers.
 */
final class ApprovalSummary
{
    /**
     * The parameters every gated payment operation shares.
     *
     * @param  array{value: int, currency: string}  $amount
     * @return array{payment: string, amount: array{value: int, currency: string}, payable: string, payer: string, method: array{type: string|null, brand: string|null, last_four: string|null}|null}
     */
    public static function forPayment(PaymentModel $payment, array $amount): array
    {
        return [
            'payment' => $payment->public_id,
            'amount' => ['value' => $amount['value'], 'currency' => strtoupper($amount['currency'])],
            'payable' => self::payableName($payment),
            'payer' => self::payerLabel(new Payer($payment->payer_type, $payment->payer_id)),
            'method' => self::paymentMethod($payment),
        ];
    }

    /**
     * The summary lines of a gated operation's parameters, label => value.
     *
     * @param  array<array-key, mixed>  $parameters
     * @param  array<string, string>  $extra
     * @return array<string, string>
     */
    public static function lines(array $parameters, array $extra = []): array
    {
        $lines = [];
        $amount = $parameters['amount'] ?? null;

        if (is_array($amount) && is_int($amount['value'] ?? null) && is_string($amount['currency'] ?? null)) {
            $lines['Amount'] = self::money($amount['value'], $amount['currency']);
        }

        foreach (['payable' => 'Payable', 'payer' => 'Payer'] as $key => $label) {
            if (is_string($parameters[$key] ?? null) && $parameters[$key] !== '') {
                $lines[$label] = $parameters[$key];
            }
        }

        $method = is_array($parameters['method'] ?? null) ? self::methodLabel($parameters['method']) : null;

        if ($method !== null) {
            $lines['Method'] = $method;
        }

        if (is_string($parameters['payment'] ?? null)) {
            $lines['Payment'] = $parameters['payment'];
        }

        return $lines + $extra;
    }

    /**
     * An amount in minor units, formatted with its currency's ISO 4217
     * exponent and no floating point: `12.50 USD`, `1250 JPY`, `1.250 KWD`.
     */
    public static function money(int $minor, string $currency): string
    {
        $code = strtoupper($currency);
        $exponent = Currency::isKnown($code) ? Currency::of($code)->exponent() : 2;
        $digits = str_pad((string) abs($minor), $exponent + 1, '0', STR_PAD_LEFT);
        $sign = $minor < 0 ? '-' : '';

        if ($exponent === 0) {
            return $sign.$digits.' '.$code;
        }

        return $sign.substr($digits, 0, -$exponent).'.'.substr($digits, -$exponent).' '.$code;
    }

    /**
     * How a payer is shown: its model's `name` when it has one, else its
     * `{type}:{id}` key. Never an email or address.
     */
    public static function payerLabel(Payer $payer): string
    {
        $model = $payer->model ?? self::payerModel($payer);
        $name = $model?->getAttribute('name');

        return is_string($name) && $name !== '' ? $name : $payer->key();
    }

    /**
     * A stored method as the summary shows it.
     *
     * @return array{type: string|null, brand: string|null, last_four: string|null}
     */
    public static function method(MethodModel $method): array
    {
        return ['type' => $method->type, 'brand' => $method->brand, 'last_four' => $method->last4];
    }

    /**
     * What a payment pays for: its lines' descriptions (the first three),
     * else its payable type.
     */
    public static function payableName(PaymentModel $payment): string
    {
        $descriptions = $payment->lines()->orderBy('id')->pluck('description')
            ->filter(static fn (mixed $description): bool => is_string($description) && $description !== '')
            ->values();

        if ($descriptions->isEmpty()) {
            return $payment->payable_type;
        }

        $name = $descriptions->take(3)->implode(', ');

        return $descriptions->count() > 3 ? $name.sprintf(' and %d more', $descriptions->count() - 3) : $name;
    }

    /**
     * @return array{type: string|null, brand: string|null, last_four: string|null}|null
     */
    private static function paymentMethod(PaymentModel $payment): ?array
    {
        $method = $payment->method_id === null ? null : MethodModel::query()->withTrashed()->find($payment->method_id);

        if ($method instanceof MethodModel) {
            return self::method($method);
        }

        $summary = $payment->method_summary;

        if (! is_array($summary)) {
            return null;
        }

        $string = static fn (string $key): ?string => is_string($summary[$key] ?? null) ? $summary[$key] : null;

        return ['type' => $string('type') ?? $payment->method_type, 'brand' => $string('brand'), 'last_four' => $string('last_four')];
    }

    /**
     * `Visa •••• 4242`, `Bank account •••• 6789`, or null when nothing is
     * known of the method.
     *
     * @param  array<array-key, mixed>  $method
     */
    private static function methodLabel(array $method): ?string
    {
        $brand = is_string($method['brand'] ?? null) && $method['brand'] !== '' ? $method['brand'] : null;
        $type = is_string($method['type'] ?? null) && $method['type'] !== '' ? $method['type'] : null;
        $lastFour = is_string($method['last_four'] ?? null) && $method['last_four'] !== '' ? $method['last_four'] : null;
        $name = $brand ?? ($type === null ? null : str_replace('_', ' ', $type));

        if ($name === null && $lastFour === null) {
            return null;
        }

        return trim(ucfirst($name ?? 'Method').($lastFour === null ? '' : ' •••• '.$lastFour));
    }

    private static function payerModel(Payer $payer): ?Model
    {
        $class = PayerTypes::classFor($payer->type);

        return $class === null ? null : $class::query()->find($payer->id);
    }
}
