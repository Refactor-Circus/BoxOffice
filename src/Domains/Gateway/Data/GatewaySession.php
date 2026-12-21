<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Data;

use DateTimeImmutable;

/**
 * A client session at the gateway (Adyen `/sessions`, a Stripe client
 * secret): its id, what the client SDK needs to start, and when it
 * expires, where the gateway says.
 */
final readonly class GatewaySession
{
    /**
     * @param  array<string, mixed>  $clientPayload
     */
    public function __construct(
        public string $reference,
        public array $clientPayload,
        public ?DateTimeImmutable $expiresAt = null,
    ) {}
}
