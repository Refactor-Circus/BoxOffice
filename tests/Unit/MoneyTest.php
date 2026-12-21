<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Exceptions\CurrencyMismatchException;
use RefactorCircus\BoxOffice\Exceptions\InvalidAmountException;
use RefactorCircus\BoxOffice\Support\Currency;
use RefactorCircus\BoxOffice\Support\Money;

it('holds integer minor units in a currency, in JPY, USD and KWD alike', function (string $code, int $minor): void {
    $money = Money::of($minor, $code);

    expect($money->minor)->toBe($minor)
        ->and($money->currencyCode())->toBe($code)
        ->and($money->toArray())->toBe(['value' => $minor, 'currency' => $code])
        ->and(json_encode($money))->toBe(json_encode(['value' => $minor, 'currency' => $code]));
})->with([
    'JPY, exponent 0' => ['JPY', 1500],
    'USD, exponent 2' => ['USD', 1050],
    'KWD, exponent 3' => ['KWD', 12345],
]);

it('adds, subtracts and compares within a currency', function (): void {
    $ten = Money::of(1000, 'USD');
    $three = Money::of(300, Currency::of('USD'));

    expect($ten->add($three)->minor)->toBe(1300)
        ->and($ten->subtract($three)->minor)->toBe(700)
        ->and($three->subtract($ten)->isNegative())->toBeTrue()
        ->and(Money::zero('USD')->isZero())->toBeTrue()
        ->and($ten->isPositive())->toBeTrue()
        ->and($ten->compare($three))->toBe(1)
        ->and($three->compare($ten))->toBe(-1)
        ->and($ten->compare(Money::of(1000, 'USD')))->toBe(0)
        ->and($ten->greaterThan($three))->toBeTrue()
        ->and($ten->greaterThanOrEqual(Money::of(1000, 'USD')))->toBeTrue()
        ->and($three->lessThan($ten))->toBeTrue()
        ->and($three->lessThanOrEqual($three))->toBeTrue()
        ->and($ten->equals(Money::of(1000, 'USD')))->toBeTrue();
});

it('is immutable', function (): void {
    $ten = Money::of(1000, 'USD');

    $ten->add(Money::of(1, 'USD'));

    expect($ten->minor)->toBe(1000);
});

it('refuses arithmetic and comparison across currencies', function (Closure $operation): void {
    $operation(Money::of(1000, 'USD'), Money::of(1000, 'EUR'));
})->with([
    'add' => [fn (Money $a, Money $b): Money => $a->add($b)],
    'subtract' => [fn (Money $a, Money $b): Money => $a->subtract($b)],
    'compare' => [fn (Money $a, Money $b): int => $a->compare($b)],
    'greater than' => [fn (Money $a, Money $b): bool => $a->greaterThan($b)],
    'less than or equal' => [fn (Money $a, Money $b): bool => $a->lessThanOrEqual($b)],
])->throws(CurrencyMismatchException::class);

it('never calls amounts in different currencies equal', function (): void {
    expect(Money::of(1000, 'USD')->equals(Money::of(1000, 'EUR')))->toBeFalse();
});

it('reads its API shape, refusing floats and decimal or numeric strings', function (mixed $value): void {
    Money::fromArray(['value' => $value, 'currency' => 'USD']);
})->with([10.5, 10.0, '10.50', '1050', null, true])->throws(InvalidAmountException::class);

it('reads a well-formed API amount', function (): void {
    expect(Money::fromArray(['value' => 1050, 'currency' => 'usd'])->equals(Money::of(1050, 'USD')))->toBeTrue();
});

it('refuses a malformed API amount', function (array $data): void {
    Money::fromArray($data);
})->with([
    'no value' => [['currency' => 'USD']],
    'no currency' => [['value' => 100]],
    'currency not a string' => [['value' => 100, 'currency' => 840]],
])->throws(InvalidAmountException::class);

it('refuses to overflow into a float', function (): void {
    Money::of(PHP_INT_MAX, 'USD')->add(Money::of(1, 'USD'));
})->throws(InvalidAmountException::class);
