<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for CancelPaymentAction (`POST payments/{payment}/cancel`): why the
 * payment is voided, kept as its `cancellation_reason`.
 */
final readonly class CancelPaymentData extends Data
{
    public function __construct(
        public ?string $reason = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'reason' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
