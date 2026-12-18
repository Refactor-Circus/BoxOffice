<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Data;

use DateTimeImmutable;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\TokenEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * One verified, scope-checked webhook notification, gateway-neutral.
 *
 * `type` is the gateway's own event name, kept for the record; nothing
 * outside the driver reads it. `category` routes the notification and
 * `success` says whether what it reports succeeded, already normalised
 * (a "capture failed" or "refund reversed" notification is `false`).
 * Dispute notifications carry `disputeStatus` (and `respondBy`), token
 * notifications `tokenEvent`. `dedupeKey` is unique per
 * gateway for one event, so a redelivery is recognised. `reference` is the
 * gateway's id for what the event is about (a capture's or refund's own
 * id for those), `originalReference` the payment's gateway id it modifies,
 * `merchantReference` the package's reference. Token events fill `token`,
 * `customerReference` and `method`; an authorisation that stored a method
 * fills them too. `payload` is the raw item, stored
 * encrypted and never logged.
 */
final readonly class GatewayNotification
{
    /**
     * @param  array<array-key, mixed>  $payload
     */
    public function __construct(
        public EventCategory $category,
        public string $type,
        public string $dedupeKey,
        public bool $success,
        public DateTimeImmutable $occurredAt,
        public string $account,
        public string $environment,
        public array $payload,
        public ?string $reference = null,
        public ?string $originalReference = null,
        public ?string $merchantReference = null,
        public ?Money $amount = null,
        public ?string $reason = null,
        public ?string $token = null,
        public ?string $customerReference = null,
        public ?MethodSummary $method = null,
        public ?DisputeStatus $disputeStatus = null,
        public ?DateTimeImmutable $respondBy = null,
        public ?TokenEvent $tokenEvent = null,
    ) {}
}
