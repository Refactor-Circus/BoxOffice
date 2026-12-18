<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Data;

use Illuminate\Validation\Rule;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventStatus;
use RefactorCircus\Keystone\Data\Data;
use RefactorCircus\Keystone\Pagination\Pagination;

/**
 * Input for ListGatewayEventsAction: optional filters by status, category
 * and gateway, and the page. Newest first.
 */
final readonly class ListGatewayEventsData extends Data
{
    public function __construct(
        public ?EventStatus $status = null,
        public ?EventCategory $category = null,
        public ?string $gateway = null,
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
            'status' => ['sometimes', 'nullable', Rule::enum(EventStatus::class)],
            'category' => ['sometimes', 'nullable', Rule::enum(EventCategory::class)],
            'gateway' => ['sometimes', 'nullable', 'string', 'max:64'],
        ] + self::pagination()->rules();
    }
}
