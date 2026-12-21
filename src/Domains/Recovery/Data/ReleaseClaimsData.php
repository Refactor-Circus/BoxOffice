<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for `box-office:release-claims` (AC 59): the payable keys whose
 * claims to release, why, who does it, and whether to apply (else a
 * preview).
 */
final readonly class ReleaseClaimsData extends Data
{
    /**
     * @param  list<string>  $keys
     */
    public function __construct(
        public array $keys = [],
        public ?string $reason = null,
        public ?string $actor = null,
        public bool $apply = false,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'keys' => ['sometimes', 'array'],
            'keys.*' => ['string', 'max:128'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'actor' => ['sometimes', 'nullable', 'string', 'max:255'],
            'apply' => ['sometimes', 'boolean'],
        ];
    }
}
