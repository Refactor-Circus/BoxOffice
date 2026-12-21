<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for CapturePaymentAction (`POST payments/{payment}/captures`): the
 * amount to capture, by default everything still capturable, and whether
 * this is the last capture (`final`), which releases the rest of the
 * authorisation once it succeeds.
 */
final readonly class CapturePaymentData extends Data
{
    public function __construct(
        public ?AmountData $amount = null,
        public bool $final = false,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return AmountData::optional('amount') + [
            'final' => ['sometimes', 'boolean'],
        ];
    }
}
