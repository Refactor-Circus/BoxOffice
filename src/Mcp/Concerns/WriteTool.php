<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Mcp\Concerns;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Support\Approvals\ActionApprovals;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use Throwable;

/**
 * What BoxOffice's MCP write tools share (AC 61): the `idempotency_key`
 * and approval arguments, and registration only while
 * `box-office.mcp.writes.enabled` is on and the default gateway offers the
 * tool's capability (a capture tool is hidden for a gateway that cannot
 * capture, AC 32).
 */
trait WriteTool
{
    /**
     * Whether the tool registers: writes are on, and the default gateway
     * offers the capability it needs (a `Gateway\Contracts` interface), if
     * any.
     *
     * @param  class-string|null  $capability
     */
    protected function writable(?string $capability = null): bool
    {
        if (! app(PackageRegistry::class)->get('box-office')->active('mcp-writes')) {
            return false;
        }

        if ($capability === null) {
            return true;
        }

        try {
            return app(GatewayManager::class)->supports($capability);
        } catch (Throwable) {
            // A default gateway that cannot even be built offers nothing.
            return false;
        }
    }

    /**
     * @return array<string, Type>
     */
    protected function writeSchema(JsonSchema $schema): array
    {
        return [
            'idempotency_key' => $schema->string()->description('A unique key for this write, 1-255 visible ASCII characters, such as a UUID. Repeat the call with the same key (and arguments) to retry safely: it runs once, and a repeat answers the first result.')->required(),
        ] + app(ActionApprovals::class)->schema($schema);
    }
}
