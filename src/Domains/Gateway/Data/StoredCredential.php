<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Data;

use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Initiator;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\StoredCredentialUsage;

/**
 * The card schemes' stored-credential flags for one payment: who started
 * it (customer = CIT, merchant = MIT), whether a credential is being stored
 * for the first time or reused, the agreement it is stored under, and, on a
 * subsequent merchant-initiated payment, the network transaction reference
 * of the first one.
 */
final readonly class StoredCredential
{
    public function __construct(
        public Initiator $initiator = Initiator::Customer,
        public StoredCredentialUsage $usage = StoredCredentialUsage::None,
        public ?Agreement $agreement = null,
        public ?string $networkTransactionReference = null,
    ) {}

    public static function none(): self
    {
        return new self;
    }

    public function isMerchantInitiated(): bool
    {
        return $this->initiator === Initiator::Merchant;
    }

    public function isSubsequent(): bool
    {
        return $this->usage === StoredCredentialUsage::Subsequent;
    }
}
