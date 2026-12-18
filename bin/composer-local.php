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
 */
$root = dirname(__DIR__);

/** @var array<string, array{dir: string, package: string, version: string}> $pending */
$pending = [
    // Guardian's action approvals (Approvals::define()/run(), RequiresApproval).
    'Guardian' => [
        'dir' => 'Guardian--2026-12-18-1224-action-approvals',
        'package' => 'refactor-circus/guardian',
        'version' => '3.2.0',
    ],
];

$manifest = json_decode(file_get_contents($root.'/composer.json'), flags: JSON_THROW_ON_ERROR);

$repositories = $manifest->repositories ?? [];

$paths = [];

foreach ($repositories as $repository) {
    if (($repository->type ?? null) !== 'vcs') {
        continue;
    }

    $name = basename($repository->url, '.git');
    $override = $pending[$name] ?? null;
    $sibling = dirname($root).'/'.($override['dir'] ?? $name);

    if (! is_dir($sibling)) {
        continue;
    }

    $path = [
        'type' => 'path',
        'url' => '../'.basename($sibling),
    ];

    if ($override !== null) {
        $path['options'] = ['versions' => [$override['package'] => $override['version']]];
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
