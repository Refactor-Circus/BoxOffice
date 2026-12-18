<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support;

use JsonSerializable;
use RefactorCircus\BoxOffice\Exceptions\CurrencyMismatchException;
use RefactorCircus\BoxOffice\Exceptions\InvalidAmountException;
use RefactorCircus\BoxOffice\Exceptions\UnknownCurrencyException;

/**
 * An amount of money: an integer number of minor units (cents, yen, fils)
 * and its ISO 4217 currency. Immutable; there is no float in or out, and
 * arithmetic or comparison across currencies throws.
 *
 * The API and events carry it as `{"value": 1050, "currency": "USD"}`.
 */
final readonly class Money implements JsonSerializable
{
    private function __construct(
        public int $minor,
        public Currency $currency,
    ) {}

    /**
     * @throws UnknownCurrencyException
     */
    public static function of(int $minor, string|Currency $currency): self
    {
        return new self($minor, $currency instanceof Currency ? $currency : Currency::of($currency));
    }

    public static function zero(string|Currency $currency): self
    {
        return self::of(0, $currency);
    }

    /**
     * Money from its API shape. The value must be an integer: floats,
     * decimal strings and numeric strings are refused.
     *
     * @param  array<array-key, mixed>  $data
     *
     * @throws InvalidAmountException
     * @throws UnknownCurrencyException
     */
    public static function fromArray(array $data): self
    {
        if (! array_key_exists('value', $data) || ! is_string($data['currency'] ?? null)) {
            throw InvalidAmountException::malformed();
        }

        if (! is_int($data['value'])) {
            throw InvalidAmountException::notMinorUnits($data['value']);
        }

        return self::of($data['value'], $data['currency']);
    }

    public function currencyCode(): string
    {
        return $this->currency->code;
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(self::checked($this->minor + $other->minor), $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(self::checked($this->minor - $other->minor), $this->currency);
    }

    public function isZero(): bool
    {
        return $this->minor === 0;
    }

    public function isNegative(): bool
    {
        return $this->minor < 0;
    }

    public function isPositive(): bool
    {
        return $this->minor > 0;
    }

    /**
     * -1, 0 or 1 as this amount is less than, equal to or greater than the
     * other.
     *
     * @throws CurrencyMismatchException
     */
    public function compare(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->minor <=> $other->minor;
    }

    public function greaterThan(self $other): bool
    {
        return $this->compare($other) > 0;
    }

    public function greaterThanOrEqual(self $other): bool
    {
        return $this->compare($other) >= 0;
    }

    public function lessThan(self $other): bool
    {
        return $this->compare($other) < 0;
    }

    public function lessThanOrEqual(self $other): bool
    {
        return $this->compare($other) <= 0;
    }

    /**
     * Same amount, same currency. Amounts in different currencies are never
     * equal (and do not throw).
     */
    public function equals(self $other): bool
    {
        return $this->currency->equals($other->currency) && $this->minor === $other->minor;
    }

    /**
     * @return array{value: int, currency: string}
     */
    public function toArray(): array
    {
        return ['value' => $this->minor, 'currency' => $this->currency->code];
    }

    /**
     * @return array{value: int, currency: string}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @throws CurrencyMismatchException
     */
    public function assertSameCurrency(self $other): void
    {
        if (! $this->currency->equals($other->currency)) {
            throw CurrencyMismatchException::between($this->currency->code, $other->currency->code);
        }
    }

    /**
     * Integer arithmetic past PHP_INT_MAX turns into a float; refuse it.
     */
    private static function checked(int|float $minor): int
    {
        if (! is_int($minor)) {
            throw InvalidAmountException::overflow();
        }

        return $minor;
    }
}
