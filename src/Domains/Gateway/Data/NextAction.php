<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Data;

use RefactorCircus\BoxOffice\Domains\Gateway\Enums\NextActionType;

/**
 * What the client must do next, gateway-neutral: the type, and the payload
 * the gateway's client SDK needs to do it (Adyen's `action` object, a
 * Stripe client secret). The payload is stored encrypted and handed to the
 * client as is.
 */
final readonly class NextAction
{
    /**
     * @param  array<string, mixed>  $clientPayload
     */
    public function __construct(
        public NextActionType $type,
        public array $clientPayload = [],
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $type = NextActionType::tryFrom(is_string($data['type'] ?? null) ? $data['type'] : '') ?? NextActionType::Await;
        $payload = is_array($data['client_payload'] ?? null) ? $data['client_payload'] : [];

        /** @var array<string, mixed> $payload */
        return new self($type, $payload);
    }

    /**
     * @return array{type: string, client_payload: array<string, mixed>}
     */
    public function toArray(): array
    {
        return ['type' => $this->type->value, 'client_payload' => $this->clientPayload];
    }
}
