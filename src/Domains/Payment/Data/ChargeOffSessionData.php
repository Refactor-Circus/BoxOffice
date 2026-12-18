<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use Illuminate\Validation\Rule;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureMethod;
use RefactorCircus\Keystone\Data\Data;

/**
 * Input for `BoxOffice::chargeOffSession()`: a merchant-initiated charge of
 * a stored method (MIT), from host code such as a scheduler. The method
 * must have been saved under an agreement of the same type
 * (`subscription` or `unscheduled`; `card_on_file` only allows the payer's
 * own reuse). `idempotency_key` makes a retried run return the payment the
 * first run made instead of charging twice.
 */
final readonly class ChargeOffSessionData extends Data
{
    /**
     * @param  array<array-key, mixed>  $payable
     */
    public function __construct(
        public string $payableType,
        public array $payable,
        public string $method,
        public Agreement $agreement,
        public string $idempotencyKey,
        public ?CaptureMethod $captureMethod = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'payable_type' => ['required', 'string', 'max:64'],
            'payable' => ['present', 'array'],
            'method' => ['required', 'string', 'max:64'],
            'agreement' => ['required', Rule::enum(Agreement::class)],
            'idempotency_key' => ['required', 'string', 'regex:/\A[\x21-\x7E]{1,255}\z/'],
            'capture_method' => ['sometimes', 'nullable', Rule::enum(CaptureMethod::class)],
        ];
    }
}
