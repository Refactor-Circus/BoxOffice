<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Exceptions\UnknownCurrencyException;
use RefactorCircus\BoxOffice\Support\Currency;

it('reads each currency\'s exponent from the ISO 4217 table', function (string $code, int $exponent): void {
    expect(Currency::of($code)->exponent())->toBe($exponent);
})->with([
    'yen, no minor unit' => ['JPY', 0],
    'US dollar, cents' => ['USD', 2],
    'Kuwaiti dinar, fils' => ['KWD', 3],
    'Unidad de Fomento, a funds code' => ['CLF', 4],
]);

it('lets a gateway override the exponent', function (): void {
    expect(Currency::of('ISK')->exponent())->toBe(0)
        ->and(Currency::of('ISK')->exponent(2))->toBe(2);
});

it('normalises the code\'s case', function (): void {
    expect(Currency::of('usd')->code)->toBe('USD')
        ->and(Currency::of('usd')->equals(Currency::of('USD')))->toBeTrue();
});

it('marks funds codes', function (): void {
    expect(Currency::of('CLF')->fund)->toBeTrue()
        ->and(Currency::of('CLP')->fund)->toBeFalse();
});

it('refuses codes that are not ISO 4217 currencies', function (string $code): void {
    Currency::of($code);
})->with(['ZZZ', 'US', 'USDX', ''])->throws(UnknownCurrencyException::class);

it('refuses codes without a minor unit, which are not money', function (string $code): void {
    expect(Currency::isKnown($code))->toBeFalse();

    Currency::of($code);
})->with(['XAU', 'XDR', 'XXX'])->throws(UnknownCurrencyException::class, 'has no minor unit');

it('lists the currencies it takes', function (): void {
    expect(Currency::codes())->toContain('USD', 'EUR', 'JPY', 'KWD')
        ->not->toContain('XAU', 'XXX');
});
