<?php

/**
 * Regenerates composer.local.json from composer.json, prepending a path
 * repository for every sibling package checkout (../<Repo>) ahead of the VCS
 * repositories so development installs symlink the local checkouts instead
 * of cloning git. Everything else is copied verbatim: the manifests must only
 * differ in where the custom packages are sourced from.
 *
 * Composer consults repositories in order, so a package with a local checkout
 * resolves from the path repository while anything without a sibling checkout
 * still falls back to its VCS repository.
 *
 * Use via the composer scripts, which point COMPOSER at the generated file:
 *
 *     composer local:install
 *     composer local:update
 *
 * composer.local.json and composer.local.lock are gitignored; the committed
 * composer.json (VCS-based) is what CI installs.
 *
 * PENDING lists siblings whose required release is not merged yet: the local
 * install links their job worktree instead of the main checkout, under the
 * version the release will carry. Drop an entry once that release is tagged.
 *
 * composer.local.pending.json (gitignored, optional) overrides or adds
 * entries for this checkout only, as `{"<Repo>": {"dir": ..., "package": ...,
 * "version": ...}}`; its `dir` may be an absolute path. Use it to link a
 * sibling's work in progress (or a patched copy of it) without committing
 * the path.
 *
 * An entry with `alias` also offers its version under that alias (an inline
 * alias on the root requirement), for siblings that still require the
 * previous major: Guardian 3.2, Impex and Roster require keen ^3.0 until
 * they adopt Keen 4, while BoxOffice requires keen ^4.0. Drop it then.
 */
$root = dirname(__DIR__);

/** @var array<string, array{dir: string, package: string, version: string, alias?: string}> $pending */
$pending = [
    // Guardian's action approvals (Approvals::define()/run(), RequiresApproval).
    'Guardian' => [
        'dir' => 'Guardian--2026-12-18-1224-action-approvals',
        'package' => 'refactor-circus/guardian',
        'version' => '3.2.0',
    ],
    // Keen 4.0: history is opt-in per package (historyRoutes(),
    // historyTools(), redactFor()).
    'Keen' => [
        'dir' => 'Keen--2026-12-18-1750-history-is-opt-in-per-package',
        'package' => 'refactor-circus/keen',
        'version' => '4.0.0',
        'alias' => '3.99.0',
    ],
    // Keystone: MCP output schemas accept JSON objects.
    'Keystone' => [
        'dir' => 'Keystone--2026-12-18-1414-mcp-schemas-accept-json-objects',
        'package' => 'refactor-circus/keystone',
        'version' => '3.0.4',
    ],
];

if (is_file($root.'/composer.local.pending.json')) {
    /** @var array<string, array{dir: string, package: string, version: string, alias?: string}> $local */
    $local = json_decode((string) file_get_contents($root.'/composer.local.pending.json'), true, flags: JSON_THROW_ON_ERROR);
    $pending = [...$pending, ...$local];
}

$manifest = json_decode(file_get_contents($root.'/composer.json'), flags: JSON_THROW_ON_ERROR);

$repositories = $manifest->repositories ?? [];

$paths = [];

foreach ($repositories as $repository) {
    if (($repository->type ?? null) !== 'vcs') {
        continue;
    }

    $name = basename($repository->url, '.git');
    $override = $pending[$name] ?? null;
    $dir = $override['dir'] ?? $name;
    $sibling = str_starts_with($dir, '/') ? $dir : dirname($root).'/'.$dir;

    if (! is_dir($sibling)) {
        continue;
    }

    $path = [
        'type' => 'path',
        'url' => str_starts_with($dir, '/') ? $dir : '../'.basename($sibling),
    ];

    if ($override !== null) {
        $path['options'] = ['versions' => [$override['package'] => $override['version']]];

        if (isset($override['alias']) && isset($manifest->require->{$override['package']})) {
            $manifest->require->{$override['package']} = $override['version'].' as '.$override['alias'];
        }
    }

    $paths[] = $path;
}

$manifest->repositories = [...$paths, ...$repositories];

// A linked checkout offers only its branch (dev-main, aliased to its next
// minor), so the local manifest accepts dev stability; prefer-stable keeps
// every package without a local checkout on its stable release.
$manifest->{'minimum-stability'} = 'dev';
$manifest->{'prefer-stable'} = true;

file_put_contents(
    $root.'/composer.local.json',
    json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL,
);

echo 'Regenerated composer.local.json ('.count($paths)." local path repositories)\n";
