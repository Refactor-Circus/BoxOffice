<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payable\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for ListPayablesAction: which of the payer's payables (the payable
 * type decides what a status means; `open` by default) and the page.
 */
final readonly class ListPayablesData extends Data
{
    public function __construct(
        public string $status = 'open',
        public int $page = 1,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', 'max:32'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
