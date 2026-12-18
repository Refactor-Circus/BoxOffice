<?php

declare(strict_types=1);

/**
 * CI keeps the committed document, client and Atrium build in step with
 * their sources (criterion 29): the `client` job regenerates the document
 * and the client, the `ui` job checks, tests and rebuilds the module, and
 * each fails on any diff.
 */
function boxOfficeWorkflow(): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/.github/workflows/tests.yml');
}

it('regenerates the document and the client in a client job, failing on a diff', function (): void {
    expect(boxOfficeWorkflow())->toContain("\n  client:\n")
        ->toContain('run: composer client:generate')
        ->toContain('run: npm --prefix client run typecheck')
        ->toContain('run: git diff --exit-code -- openapi.json client');
});

it('checks, tests and rebuilds the Atrium module in a ui job, failing on a diff', function (): void {
    $workflow = boxOfficeWorkflow();
    $ui = substr($workflow, (int) strpos($workflow, "\n  ui:\n"));

    expect($workflow)->toContain("\n  ui:\n")
        ->and($ui)->toContain('working-directory: atrium')
        ->toContain('run: pnpm install --frozen-lockfile')
        ->toContain('run: pnpm typecheck')
        ->toContain('run: pnpm test')
        ->toContain('run: pnpm build')
        ->toContain('run: git diff --exit-code -- ../dist/atrium');
});
