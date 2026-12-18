<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use Illuminate\Validation\Rule;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\Keystone\Data\Data;
use RefactorCircus\Keystone\Pagination\Pagination;

/**
 * Input for ListPaymentsAction: optional filters by status and payable
 * type, and the page. Newest first.
 */
final readonly class ListPaymentsData extends Data
{
    public function __construct(
        public ?PaymentStatus $status = null,
        public ?string $payableType = null,
        public int $perPage = 25,
        public int $page = 1,
    ) {}

    public static function pagination(): Pagination
    {
        return Pagination::pages(default: 25, max: 100);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'status' => ['sometimes', 'nullable', Rule::enum(PaymentStatus::class)],
            'payable_type' => ['sometimes', 'nullable', 'string', 'max:64'],
        ] + self::pagination()->rules();
    }
}
