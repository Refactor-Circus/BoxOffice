<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Data;

use RefactorCircus\Keystone\Data\Data;
use RefactorCircus\Keystone\Pagination\Pagination;

/**
 * Input for ListMethodsAction: an optional method type, another payer
 * (`payer_type` and `payer_id`, only with `manage_any_method`), and the
 * page. Newest first.
 */
final readonly class ListMethodsData extends Data
{
    public function __construct(
        public ?string $type = null,
        public ?string $payerType = null,
        public ?string $payerId = null,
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
            'type' => ['sometimes', 'nullable', 'string', 'max:64'],
            'payer_type' => ['sometimes', 'nullable', 'required_with:payer_id', 'string', 'max:255'],
            'payer_id' => ['sometimes', 'nullable', 'required_with:payer_type', 'string', 'max:255'],
        ] + self::pagination()->rules();
    }

    /**
     * Whether another payer's methods were asked for.
     */
    public function namesPayer(): bool
    {
        return $this->payerType !== null && $this->payerId !== null;
    }
}
