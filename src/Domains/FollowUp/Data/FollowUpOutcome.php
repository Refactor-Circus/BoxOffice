<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Data;

/**
 * How one delivery of a follow-up went:
 *
 * - `delivered(receipt)`: done; the remote receipt is kept;
 * - `uncertain(code)`: it may or may not have happened (becomes `unknown`,
 *   never retried blindly);
 * - `retryable(code)`: it certainly did not happen; try again (`pending`);
 * - `failed(code)`: it will never work (`failed`);
 * - `parked()`: not yet, without counting an attempt (`pending`).
 */
final readonly class FollowUpOutcome
{
    public const string DELIVERED = 'delivered';

    public const string UNCERTAIN = 'uncertain';

    public const string RETRYABLE = 'retryable';

    public const string FAILED = 'failed';

    public const string PARKED = 'parked';

    private function __construct(
        public string $kind,
        public ?string $code = null,
        public ?string $receipt = null,
    ) {}

    public static function delivered(?string $receipt = null): self
    {
        return new self(self::DELIVERED, receipt: $receipt);
    }

    public static function uncertain(string $code): self
    {
        return new self(self::UNCERTAIN, $code);
    }

    public static function retryable(string $code): self
    {
        return new self(self::RETRYABLE, $code);
    }

    public static function failed(string $code): self
    {
        return new self(self::FAILED, $code);
    }

    public static function parked(): self
    {
        return new self(self::PARKED);
    }

    public function isDelivered(): bool
    {
        return $this->kind === self::DELIVERED;
    }
}
