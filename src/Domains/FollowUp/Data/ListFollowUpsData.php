<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\FollowUp\Data;

use Illuminate\Validation\Rule;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\Keystone\Data\Data;
use RefactorCircus\Keystone\Pagination\Pagination;

/**
 * Input for ListFollowUpsAction: optional filters by payment (its public
 * id), state and name, `needs_attention` for the follow-ups an operator
 * must look at (`unknown` or `failed`), and the page. Newest first.
 */
final readonly class ListFollowUpsData extends Data
{
    public function __construct(
        public ?string $payment = null,
        public ?FollowUpState $state = null,
        public ?string $name = null,
        public bool $needsAttention = false,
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
            'payment' => ['sometimes', 'nullable', 'string', 'max:64'],
            'state' => ['sometimes', 'nullable', Rule::enum(FollowUpState::class)],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'needs_attention' => ['sometimes', 'boolean'],
        ] + self::pagination()->rules();
    }
}
