<?php

declare(strict_types=1);

/**
 * The TypeScript client, @refactor-circus/box-office-client (criteria 11 to
 * 13): generated from the committed openapi.json and stamped with its hash,
 * so a client left stale fails here without Node. Regenerate both with
 * `composer client:generate`; CI's `client` job rebuilds it.
 */
const BOX_OFFICE_CLIENT_REGENERATE = 'The TypeScript client is out of date: run `composer client:generate` and commit the result.';

function boxOfficeClientPath(string $path = ''): string
{
    return dirname(__DIR__, 2).($path === '' ? '' : '/'.$path);
}

/**
 * @return array<string, mixed>
 */
function boxOfficeClientJson(string $path): array
{
    /** @var array<string, mixed> */
    return json_decode((string) file_get_contents(boxOfficeClientPath($path)), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * A file of the generated client, as a string.
 */
function boxOfficeClientFile(string $path): string
{
    return (string) file_get_contents(boxOfficeClientPath('client/'.$path));
}

it('stamps the client with the committed openapi.json', function (): void {
    $stamp = trim(boxOfficeClientFile('openapi.sha256'));
    $expected = hash('sha256', str_replace("\r\n", "\n", (string) file_get_contents(boxOfficeClientPath('openapi.json'))));

    expect($stamp)->toBe($expected, BOX_OFFICE_CLIENT_REGENERATE);
});

it('writes the stamp with bin/client-stamp.php', function (): void {
    $source = (string) file_get_contents(boxOfficeClientPath('bin/client-stamp.php'));

    expect($source)->toContain("'/openapi.json'")
        ->toContain("'/client/openapi.sha256'")
        ->toContain("hash('sha256'");
});

it('commits the generated schema and the built client', function (string $path): void {
    expect(boxOfficeClientPath('client/'.$path))->toBeFile();
})->with([
    'src/schema.d.ts',
    'src/index.ts',
    'dist/index.js',
    'dist/index.d.ts',
    'package.json',
    'package-lock.json',
    'tsconfig.json',
    'openapi.sha256',
]);

it('generates the schema from every documented path', function (): void {
    $schema = boxOfficeClientFile('src/schema.d.ts');

    expect($schema)->toContain('export interface paths', 'export interface components');

    foreach (array_keys((array) boxOfficeClientJson('openapi.json')['paths']) as $path) {
        expect(str_contains($schema, '"'.$path.'": {'))->toBeTrue(BOX_OFFICE_CLIENT_REGENERATE.' Missing: '.$path);
    }
});

it('publishes @refactor-circus/box-office-client 0.1.0 as an esm package built into dist', function (): void {
    $manifest = boxOfficeClientJson('client/package.json');

    expect($manifest['name'])->toBe('@refactor-circus/box-office-client')
        ->and($manifest['version'])->toBe('0.1.0')
        ->and($manifest['type'])->toBe('module')
        ->and($manifest['types'])->toBe('./dist/index.d.ts')
        ->and($manifest['exports'])->toBe([
            '.' => [
                'types' => './dist/index.d.ts',
                'import' => './dist/index.js',
            ],
        ]);
});

it('depends on openapi-fetch only and pins its generators exactly', function (): void {
    $manifest = boxOfficeClientJson('client/package.json');
    $devDependencies = (array) $manifest['devDependencies'];

    expect(array_keys((array) $manifest['dependencies']))->toBe(['openapi-fetch'])
        ->and($devDependencies)->toHaveKeys(['openapi-typescript', 'typescript'])
        ->and($devDependencies)->not->toHaveKey('openapi-fetch');

    foreach (['openapi-typescript', 'typescript'] as $package) {
        expect((string) $devDependencies[$package])->toMatch('/^\d+\.\d+\.\d+$/');
    }
});

it('generates the schema from openapi.json, builds with tsc and type-checks', function (): void {
    expect((array) boxOfficeClientJson('client/package.json')['scripts'])->toMatchArray([
        'generate' => 'openapi-typescript ../openapi.json -o src/schema.d.ts --empty-objects-unknown && tsc -p tsconfig.json',
        'typecheck' => 'tsc -p tsconfig.json --noEmit',
    ]);
});

it('exports createBoxOfficeClient, BoxOfficeClient and the schema types', function (string $file): void {
    $source = boxOfficeClientFile($file);

    expect($source)->toMatch('/export (declare )?function createBoxOfficeClient\(options: BoxOfficeClientOptions\)/')
        ->toMatch('/export type BoxOfficeClientOptions = ClientOptions & \{\s*baseUrl: string;\s*\}/')
        ->toMatch('/export type BoxOfficeClient\b/')
        ->toMatch('/export type \{[^}]*\bpaths\b[^}]*\}/')
        ->toMatch('/export type \{[^}]*\bcomponents\b[^}]*\}/');
})->with(['src/index.ts', 'dist/index.d.ts']);

it('builds createBoxOfficeClient on openapi-fetch', function (): void {
    expect(boxOfficeClientFile('dist/index.js'))
        ->toContain("import createClient from 'openapi-fetch';")
        ->toContain('export function createBoxOfficeClient(options) {');
});

it('regenerates through composer client:generate, with Scramble for the workbench only', function (): void {
    $composer = boxOfficeClientJson('composer.json');

    /** @var array<string, array<int, string>> $scripts */
    $scripts = $composer['scripts'];

    expect($composer['require-dev'])->toHaveKey('dedoc/scramble')
        ->and($composer['require'])->not->toHaveKey('dedoc/scramble')
        ->and($composer['suggest'] ?? [])->not->toHaveKey('dedoc/scramble')
        ->and($scripts['client:generate'])->toBe([
            '@php vendor/bin/testbench workbench:openapi openapi.json',
            'npm --prefix client ci',
            'npm --prefix client run generate',
            '@php bin/client-stamp.php',
        ]);
});

it('ships openapi.json and the client, and keeps client dependencies out of git', function (): void {
    $attributes = (string) file_get_contents(boxOfficeClientPath('.gitattributes'));
    $ignored = array_map(trim(...), file(boxOfficeClientPath('.gitignore')) ?: []);

    expect($attributes)->not->toMatch('#^/?(client|openapi\.json|bin)\b.*export-ignore#m')
        ->and($ignored)->toContain('/client/node_modules')
        ->and($ignored)->not->toContain('/client/dist');
});
