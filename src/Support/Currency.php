<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support;

use JsonSerializable;
use RefactorCircus\BoxOffice\Exceptions\UnknownCurrencyException;
use Stringable;

/**
 * An ISO 4217 currency and its minor unit, read from the bundled table
 * (`Currencies/iso4217.php`, generated from the maintenance agency's list).
 *
 * Only currencies with a minor unit are money: codes such as XAU or XXX are
 * refused. A gateway that counts a currency's minor unit differently passes
 * its own exponent to `exponent()`.
 */
final readonly class Currency implements JsonSerializable, Stringable
{
    private function __construct(
        public string $code,
        private int $minorUnits,
        public bool $fund,
    ) {}

    /**
     * The currency for an ISO 4217 code, in any letter case.
     *
     * @throws UnknownCurrencyException
     */
    public static function of(string $code): self
    {
        $code = strtoupper(trim($code));
        $entry = self::table()[$code] ?? null;

        if ($entry === null || preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            throw UnknownCurrencyException::forCode($code);
        }

        if ($entry['minor_units'] === null) {
            throw UnknownCurrencyException::withoutMinorUnit($code);
        }

        return new self($code, $entry['minor_units'], $entry['fund']);
    }

    /**
     * Whether a code is an ISO 4217 currency BoxOffice can take.
     */
    public static function isKnown(string $code): bool
    {
        $entry = self::table()[strtoupper(trim($code))] ?? null;

        return $entry !== null && $entry['minor_units'] !== null;
    }

    /**
     * Every code BoxOffice can take, sorted.
     *
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(array_filter(self::table(), fn (array $entry): bool => $entry['minor_units'] !== null));
    }

    /**
     * The number of digits after the decimal separator: ISO 4217's, unless a
     * gateway overrides it.
     */
    public function exponent(?int $override = null): int
    {
        return $override ?? $this->minorUnits;
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code;
    }

    public function jsonSerialize(): string
    {
        return $this->code;
    }

    public function __toString(): string
    {
        return $this->code;
    }

    /**
     * @return array<string, array{numeric: string, minor_units: int|null, name: string, fund: bool}>
     */
    private static function table(): array
    {
        /** @var array<string, array{numeric: string, minor_units: int|null, name: string, fund: bool}>|null $table */
        static $table = null;

        return $table ??= require __DIR__.'/Currencies/iso4217.php';
    }
}
