<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Data;

/**
 * The client SDK's result after a next action (a 3DS2 fingerprint or
 * challenge, a redirect back), sent on to the gateway to continue the
 * payment or setup. Each driver passes on only the keys it knows.
 */
final readonly class ConfirmRequest
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $merchantReference,
        public array $payload,
        public ?string $reference = null,
    ) {}
}
