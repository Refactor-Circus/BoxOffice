<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use DateTimeImmutable;
use DateTimeInterface;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayNotification;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * What a gateway said about a dispute, for `RecordDisputeAction`.
 *
 * `reference` is the gateway's id for the dispute; with the payment it
 * names one `disputes` row, created on first sight and updated after.
 * `amount` is in ISO 4217 minor units of the payment's currency; null
 * keeps the dispute's amount (a new dispute then takes the payment's
 * captured amount). `occurredAt` dates the opening or closing.
 * `fromNotification()` builds one from a normalised webhook notification.
 */
final readonly class DisputeNotice
{
    public function __construct(
        public string $reference,
        public DisputeStatus $status,
        public ?Money $amount = null,
        public ?string $reason = null,
        public ?DateTimeInterface $evidenceDueBy = null,
        public ?DateTimeInterface $occurredAt = null,
    ) {}

    /**
     * From a dispute notification: its own reference (else the payment's,
     * for gateways that file disputes under the payment's id), its
     * `disputeStatus` (`needs_response` when it has none), amount, reason
     * and `respondBy`.
     */
    public static function fromNotification(GatewayNotification $notification, ?Money $amount = null): self
    {
        return new self(
            reference: $notification->reference ?? $notification->originalReference ?? $notification->dedupeKey,
            status: $notification->disputeStatus ?? DisputeStatus::NeedsResponse,
            amount: $amount ?? $notification->amount,
            reason: $notification->reason,
            evidenceDueBy: $notification->respondBy,
            occurredAt: $notification->occurredAt,
        );
    }

    public function occurredAt(): DateTimeInterface
    {
        return $this->occurredAt ?? new DateTimeImmutable;
    }
}
