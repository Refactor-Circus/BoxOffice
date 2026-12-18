<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use Illuminate\Validation\Rule;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\Keystone\Data\Data;
use RefactorCircus\Keystone\Pagination\Pagination;

/**
 * Input for ListDisputesAction: optional filters by status and currency,
 * and the page. Newest first.
 */
final readonly class ListDisputesData extends Data
{
    public function __construct(
        public ?DisputeStatus $status = null,
        public ?string $currency = null,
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
            'status' => ['sometimes', 'nullable', Rule::enum(DisputeStatus::class)],
            'currency' => ['sometimes', 'nullable', 'string', 'size:3', 'alpha'],
        ] + self::pagination()->rules();
    }
}
