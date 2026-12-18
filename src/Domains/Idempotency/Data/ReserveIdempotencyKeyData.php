<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for ReserveIdempotencyKeyAction: the scope (actor and route hash),
 * the client's key and the request's fingerprint.
 */
final readonly class ReserveIdempotencyKeyData extends Data
{
    public function __construct(
        public string $scope,
        public string $key,
        public string $fingerprint,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'scope' => ['required', 'string', 'size:64'],
            'key' => ['required', 'string', 'regex:/\A[\x21-\x7E]{1,255}\z/'],
            'fingerprint' => ['required', 'string', 'size:64'],
        ];
    }
}
