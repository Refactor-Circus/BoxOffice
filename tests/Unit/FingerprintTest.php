<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Domains\Idempotency\Support\Fingerprint;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\RequestKey;

const FINGERPRINT_SECRET = 'fingerprint-secret';

it('is an HMAC-SHA256 of the canonical method, route, parameters and body', function (): void {
    $fingerprint = Fingerprint::of('post', 'box-office.payments.store', ['payment' => 'pay_1'], ['b' => 1, 'a' => 'x'], FINGERPRINT_SECRET);

    expect($fingerprint)
        ->toBe(hash_hmac('sha256', '["POST","box-office.payments.store",{"payment":"pay_1"},{"a":"x","b":1}]', FINGERPRINT_SECRET))
        ->toHaveLength(64);
});

it('ignores the order of object keys at every depth', function (): void {
    $one = Fingerprint::of('POST', 'route', [], ['amount' => ['value' => 100, 'currency' => 'USD'], 'method' => 'pm_1'], FINGERPRINT_SECRET);
    $two = Fingerprint::of('POST', 'route', [], ['method' => 'pm_1', 'amount' => ['currency' => 'USD', 'value' => 100]], FINGERPRINT_SECRET);

    expect($one)->toBe($two);
});

it('keeps the order of lists', function (): void {
    $one = Fingerprint::of('POST', 'route', [], ['lines' => [['id' => 1], ['id' => 2]]], FINGERPRINT_SECRET);
    $two = Fingerprint::of('POST', 'route', [], ['lines' => [['id' => 2], ['id' => 1]]], FINGERPRINT_SECRET);

    expect($one)->not->toBe($two);
});

it('sorts nested objects inside lists', function (): void {
    expect(Fingerprint::canonical(['lines' => [['b' => 2, 'a' => 1]], 'z' => null]))
        ->toBe('{"lines":[{"a":1,"b":2}],"z":null}');
});

it('writes unicode and slashes unescaped, without whitespace', function (): void {
    expect(Fingerprint::canonical(['name' => 'Zoë 日本', 'url' => 'https://example.test/a/b']))
        ->toBe('{"name":"Zoë 日本","url":"https://example.test/a/b"}');
});

it('changes with the method, route, parameters, body or secret', function (): void {
    $base = Fingerprint::of('POST', 'route', ['payment' => 'pay_1'], ['amount' => 100], FINGERPRINT_SECRET);

    expect(Fingerprint::of('DELETE', 'route', ['payment' => 'pay_1'], ['amount' => 100], FINGERPRINT_SECRET))->not->toBe($base)
        ->and(Fingerprint::of('POST', 'other', ['payment' => 'pay_1'], ['amount' => 100], FINGERPRINT_SECRET))->not->toBe($base)
        ->and(Fingerprint::of('POST', 'route', ['payment' => 'pay_2'], ['amount' => 100], FINGERPRINT_SECRET))->not->toBe($base)
        ->and(Fingerprint::of('POST', 'route', ['payment' => 'pay_1'], ['amount' => 101], FINGERPRINT_SECRET))->not->toBe($base)
        ->and(Fingerprint::of('POST', 'route', ['payment' => 'pay_1'], ['amount' => '100'], FINGERPRINT_SECRET))->not->toBe($base)
        ->and(Fingerprint::of('POST', 'route', ['payment' => 'pay_1'], ['amount' => 100], 'another-secret'))->not->toBe($base);
});

it('derives request keys and scopes from the actor, route and key', function (): void {
    expect(RequestKey::for('App\Models\User:1', 'box-office.payments.store', 'key-1'))
        ->toBe(hash('sha256', 'App\Models\User:1:box-office.payments.store:key-1'))
        ->and(RequestKey::scope('App\Models\User:1', 'box-office.payments.store'))
        ->toBe(hash('sha256', 'App\Models\User:1:box-office.payments.store'))
        ->and(RequestKey::random())->toHaveLength(64)->not->toBe(RequestKey::random());
});

it('accepts keys of 1 to 255 visible ASCII characters only', function (string $key, bool $valid): void {
    expect(RequestKey::isValidIdempotencyKey($key))->toBe($valid);
})->with([
    'uuid' => ['3f2b1c0e-8d4a-4b6f-9a1e-1c2d3e4f5a6b', true],
    'one character' => ['a', true],
    '255 characters' => [str_repeat('k', 255), true],
    'empty' => ['', false],
    '256 characters' => [str_repeat('k', 256), false],
    'space' => ['has space', false],
    'non-ASCII' => ['clé', false],
    'control character' => ["key\n", false],
]);
