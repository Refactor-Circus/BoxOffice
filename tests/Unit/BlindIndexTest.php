<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Exceptions\InvalidEncryptionKeyException;
use RefactorCircus\BoxOffice\Support\Encryption\BlindIndex;

it('hashes a token as HMAC-SHA256 under the index key', function (): void {
    $index = new BlindIndex('index-key');

    expect($index->hash('tok_123'))
        ->toBe(hash_hmac('sha256', 'tok_123', 'index-key'))
        ->toHaveLength(64);
});

it('gives the same token the same hash, and another key another hash', function (): void {
    $index = new BlindIndex('index-key');

    expect($index->hash('tok_123'))->toBe($index->hash('tok_123'))
        ->and($index->hash('tok_123'))->not->toBe($index->hash('tok_456'))
        ->and((new BlindIndex('other-key'))->hash('tok_123'))->not->toBe($index->hash('tok_123'));
});

it('refuses an empty key', function (): void {
    new BlindIndex('');
})->throws(InvalidEncryptionKeyException::class);
