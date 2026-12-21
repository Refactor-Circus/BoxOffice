<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Data;

use Illuminate\Validation\Rule;
use RefactorCircus\BoxOffice\Domains\Recovery\Enums\RecoveryOutcome;
use RefactorCircus\Keystone\Data\Data;
use RefactorCircus\Keystone\Pagination\Pagination;

/**
 * Input for ListRecoveriesAction: optional filters by payment (its public
 * id) and outcome, and the page. Newest first.
 */
final readonly class ListRecoveriesData extends Data
{
    public function __construct(
        public ?string $payment = null,
        public ?RecoveryOutcome $outcome = null,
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
            'outcome' => ['sometimes', 'nullable', Rule::enum(RecoveryOutcome::class)],
        ] + self::pagination()->rules();
    }
}
