<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Support;

/**
 * The response an idempotent operation gave, as it is stored and replayed:
 * its status, the headers worth replaying (`Content-Type`, `Location`) and
 * its body. `replayed` is true when it came from the store rather than from
 * running the operation.
 */
final readonly class IdempotentResponse
{
    /**
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public int $status,
        public array $headers,
        public string $body,
        public bool $replayed = false,
    ) {}
}
