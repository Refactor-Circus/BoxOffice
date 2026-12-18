<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use Illuminate\Validation\Rule;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\RefundReason;
use RefactorCircus\Keystone\Data\Data;

/**
 * Input for CreateRefundAction (`POST payments/{payment}/refunds`): the
 * amount, by default everything captured and not yet refunded, why, and up
 * to 20 metadata strings kept with the refund (never sent to the gateway).
 */
final readonly class CreateRefundData extends Data
{
    /**
     * @param  array<string, string|null>|null  $metadata
     */
    public function __construct(
        public ?AmountData $amount = null,
        public ?RefundReason $reason = null,
        public ?array $metadata = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return AmountData::optional('amount') + [
            'reason' => ['sometimes', 'nullable', Rule::enum(RefundReason::class)],
            'metadata' => ['sometimes', 'nullable', 'array', 'max:20'],
            'metadata.*' => ['nullable', 'string', 'max:500'],
        ];
    }
}
