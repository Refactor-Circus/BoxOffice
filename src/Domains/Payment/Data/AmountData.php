<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * An amount as the API takes it, `{value, currency}`: whole minor units of
 * an ISO 4217 currency, the same shape resources answer with. Whether the
 * currency is the payment's is the action's to check (`currency_mismatch`).
 */
final readonly class AmountData extends Data
{
    public function __construct(
        public int $value,
        public string $currency,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'value' => ['required', 'integer', 'min:1'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
        ];
    }

    /**
     * The rules for an optional amount under `$key` of a parent's input.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function optional(string $key): array
    {
        $rules = [$key => ['sometimes', 'nullable', 'array:value,currency']];

        foreach (self::rules() as $field => $fieldRules) {
            $rules[$key.'.'.$field] = ['required_with:'.$key, ...array_slice($fieldRules, 1)];
        }

        return $rules;
    }

    public function currencyCode(): string
    {
        return strtoupper($this->currency);
    }
}
