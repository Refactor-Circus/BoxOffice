<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Domains\Method\Support\RoutingNumber;

it('accepts routing numbers that pass the ABA checksum', function (string $number): void {
    expect(RoutingNumber::isValid($number))->toBeTrue();
})->with(['011000015', '021000021', '111000025', '011000138', '322271627', '800000006']);

it('refuses a wrong checksum, length, character or Federal Reserve prefix', function (string $number): void {
    expect(RoutingNumber::isValid($number))->toBeFalse();
})->with([
    'checksum' => '021000022',
    'too short' => '02100002',
    'too long' => '0210000210',
    'letters' => '02100002A',
    'prefix 13' => '130000006',
    'prefix 50' => '500000005',
    'empty' => '',
]);

it('ignores spaces, dots and dashes', function (): void {
    expect(RoutingNumber::normalise(' 0210-000.21 '))->toBe('021000021')
        ->and(RoutingNumber::isValid('0210 0002 1'))->toBeTrue();
});

it('fails validation without repeating the value', function (): void {
    $messages = [];
    $fail = function (string $message) use (&$messages): void {
        $messages[] = $message;
    };

    new RoutingNumber()->validate('bank_account.routing_number', '021000022', $fail);
    new RoutingNumber()->validate('bank_account.routing_number', '021000021', $fail);
    new RoutingNumber()->validate('bank_account.routing_number', 21000021, $fail);

    expect($messages)->toHaveCount(2)
        ->and(implode(' ', $messages))->not->toContain('021000022');
});
