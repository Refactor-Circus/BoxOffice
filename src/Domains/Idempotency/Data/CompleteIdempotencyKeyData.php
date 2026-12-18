<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for CompleteIdempotencyKeyAction: the response to keep for replay
 * (status, selected headers, body) and the record it created, if known.
 */
final readonly class CompleteIdempotencyKeyData extends Data
{
    /**
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public int $status,
        public array $headers,
        public string $body,
        public ?string $resourceType = null,
        public ?string $resourceId = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'status' => ['required', 'integer', 'between:100,599'],
            'headers' => ['present', 'array'],
            'headers.*' => ['string'],
            'body' => ['present', 'string'],
            'resource_type' => ['nullable', 'string', 'max:64'],
            'resource_id' => ['nullable', 'string', 'max:255'],
        ];
    }
}
