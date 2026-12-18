<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Mcp;

use Closure;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

/**
 * One MCP write, ready to run: the Guardian approval it needs (its action
 * key and the parameters bound into it), the work, and how the work's
 * result answers the tool.
 */
final readonly class WriteOperation
{
    /**
     * @param  array<string, mixed>  $parameters
     * @param  Closure(): mixed  $work
     * @param  Closure(mixed): (Response|ResponseFactory)  $respond
     */
    public function __construct(
        public string $action,
        public array $parameters,
        public Closure $work,
        public Closure $respond,
    ) {}
}
