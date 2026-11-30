<?php

/*
 * Vendors the docs viewers' browser bundles into resources/dist/<renderer>/.
 *
 *   php bin/docs-assets.php fetch [elements|scalar]   download the pinned npm tarball, check its
 *                                                    sha512, copy the files and write manifest.json
 *   php bin/docs-assets.php verify                   check every manifest against the files on disk
 *
 * Bumping a version: change `version`, `tarball_integrity` (from `npm view <pkg>@<v> dist.integrity`)
 * and run `fetch`; the CDN defaults in DocsAssets::DEFAULTS change with it.
 */

const BUNDLES = [
    'elements' => [
        'package' => '@stoplight/elements',
        'version' => '8.4.2',
        'license' => 'Apache-2.0',
        'tarball_integrity' => 'sha512-nJUh/fYeNKSMH8Ff+5hTs3bGfupy43VH2r994ZCNOwgc+klrv90/WQeXgkzVtBgevQpYTUfNmYSXAz1b7f1v9w==',
        'cdn' => 'https://unpkg.com/@stoplight/elements@{version}/{path}',
        'files' => [
            'script' => ['from' => 'web-components.min.js', 'name' => 'web-components-{hash}.min.js'],
            'style' => ['from' => 'styles.min.css', 'name' => 'styles-{hash}.min.css'],
        ],
        'license_files' => [
            'LICENSE' => ['from' => 'LICENSE'],
            'web-components.min.js.LICENSE.txt' => ['from' => 'web-components.min.js.LICENSE.txt'],
        ],
    ],
    'scalar' => [
        'package' => '@scalar/api-reference',
        'version' => '1.78.1',
        'license' => 'MIT',
        'tarball_integrity' => 'sha512-d2M/gvqTkvrm7YAxcCxqM1xUvB58Ec1yhfw3uPeioHeaK+6j81MU9Z3nmFkIU6O5kMZMprG3dR9VdmxOG8potA==',
        'cdn' => 'https://cdn.jsdelivr.net/npm/@scalar/api-reference@{version}/{path}',
        'files' => [
            'script' => ['from' => 'dist/browser/standalone.js', 'name' => 'standalone-{hash}.js'],
        ],
        'license_files' => [
            // The npm package ships no license file; this is the repository's, pinned to a commit.
            'LICENSE' => [
                'url' => 'https://raw.githubusercontent.com/scalar/scalar/20151e227922fb9423f71ff8e6f8b6b04c668917/LICENSE',
                'sha256' => '380cd0a6ad700e1f821f2a509f0dd9ff835041cee2d43daf5dedc1adb2bcc620',
            ],
        ],
    ],
];

$distRoot = dirname(__DIR__).'/resources/dist';

function fail(string $message): never
{
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
}

function download(string $url): string
{
    $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 60, 'follow_location' => 1]]));

    if ($body === false) {
        fail("download failed: {$url}");
    }

    return $body;
}

function sri(string $algorithm, string $bytes): string
{
    return $algorithm.'-'.base64_encode(hash($algorithm, $bytes, true));
}

/**
 * @param  array<string, mixed>  $bundle
 */
function fetchBundle(string $renderer, array $bundle, string $distRoot): void
{
    $name = substr($bundle['package'], strrpos($bundle['package'], '/') + 1);
    $tarball = "https://registry.npmjs.org/{$bundle['package']}/-/{$name}-{$bundle['version']}.tgz";
    $bytes = download($tarball);

    if (! hash_equals($bundle['tarball_integrity'], sri('sha512', $bytes))) {
        fail("{$tarball}: sha512 does not match the pinned tarball_integrity");
    }

    $scratch = sys_get_temp_dir().'/scramble-docs-assets-'.bin2hex(random_bytes(4));
    mkdir($scratch);
    file_put_contents("{$scratch}/package.tgz", $bytes);
    $archive = new PharData("{$scratch}/package.tgz");

    $read = static function (string $path) use ($archive, $tarball): string {
        $entry = "package/{$path}";

        if (! isset($archive[$entry])) {
            fail("{$tarball}: {$entry} is missing");
        }

        return $archive[$entry]->getContent();
    };

    $dir = "{$distRoot}/{$renderer}";
    is_dir($dir) || mkdir($dir, 0755, true);

    foreach (glob("{$dir}/*") ?: [] as $stale) {
        unlink($stale);
    }

    $manifest = [
        'package' => $bundle['package'],
        'version' => $bundle['version'],
        'license' => $bundle['license'],
        'tarball' => $tarball,
        'tarball_integrity' => $bundle['tarball_integrity'],
        'fetched' => date('Y-m-d'),
        'files' => [],
        'license_files' => [],
    ];

    foreach ($bundle['files'] as $slot => $file) {
        $content = $read($file['from']);
        $sha256 = hash('sha256', $content);
        $target = str_replace('{hash}', substr($sha256, 0, 8), $file['name']);
        file_put_contents("{$dir}/{$target}", $content);

        $manifest['files'][$slot] = [
            'file' => $target,
            'from' => $file['from'],
            'cdn' => str_replace(['{version}', '{path}'], [$bundle['version'], $file['from']], $bundle['cdn']),
            'sha256' => $sha256,
            'integrity' => sri('sha384', $content),
        ];
    }

    foreach ($bundle['license_files'] as $target => $file) {
        if (isset($file['url'])) {
            $content = download($file['url']);

            if (! hash_equals($file['sha256'], hash('sha256', $content))) {
                fail("{$file['url']}: sha256 does not match the pinned one");
            }
        } else {
            $content = $read($file['from']);
        }

        file_put_contents("{$dir}/{$target}", $content);
        $manifest['license_files'][$target] = ['from' => $file['url'] ?? $file['from'], 'sha256' => hash('sha256', $content)];
    }

    file_put_contents("{$dir}/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
    unset($archive);
    unlink("{$scratch}/package.tgz");
    rmdir($scratch);

    fwrite(STDOUT, "{$renderer}: {$bundle['package']}@{$bundle['version']} written to {$dir}".PHP_EOL);
}

/**
 * @return list<string>
 */
function verifyBundle(string $renderer, string $distRoot): array
{
    $dir = "{$distRoot}/{$renderer}";
    $manifest = json_decode((string) @file_get_contents("{$dir}/manifest.json"), true);

    if (! is_array($manifest)) {
        return ["{$renderer}: manifest.json is missing or invalid"];
    }

    // Fabric's manifest names a single file at its top level.
    $files = $manifest['files'] ?? ['script' => $manifest];
    $errors = [];

    if (isset(BUNDLES[$renderer]) && $manifest['version'] !== BUNDLES[$renderer]['version']) {
        $errors[] = "{$renderer}: manifest is {$manifest['version']}, the script pins ".BUNDLES[$renderer]['version'];
    }

    foreach ($files as $slot => $file) {
        $content = @file_get_contents("{$dir}/{$file['file']}");

        if ($content === false) {
            $errors[] = "{$renderer}.{$slot}: {$file['file']} is missing";

            continue;
        }

        if (hash('sha256', $content) !== $file['sha256'] || sri('sha384', $content) !== $file['integrity']) {
            $errors[] = "{$renderer}.{$slot}: {$file['file']} does not match its manifest";
        }
    }

    foreach ($manifest['license_files'] ?? [] as $target => $file) {
        $content = @file_get_contents("{$dir}/{$target}");

        if ($content === false || hash('sha256', $content) !== $file['sha256']) {
            $errors[] = "{$renderer}: license file {$target} is missing or changed";
        }
    }

    return $errors;
}

$command = $argv[1] ?? '';

if ($command === 'fetch') {
    $only = $argv[2] ?? null;

    if ($only !== null && ! isset(BUNDLES[$only])) {
        fail('unknown bundle: '.$only.' (one of: '.implode(', ', array_keys(BUNDLES)).')');
    }

    foreach (BUNDLES as $renderer => $bundle) {
        if ($only === null || $only === $renderer) {
            fetchBundle($renderer, $bundle, $distRoot);
        }
    }

    exit(0);
}

if ($command === 'verify') {
    $errors = [];

    foreach (['fabric', ...array_keys(BUNDLES)] as $renderer) {
        $errors = [...$errors, ...verifyBundle($renderer, $distRoot)];
    }

    if ($errors !== []) {
        fail(implode(PHP_EOL, $errors));
    }

    fwrite(STDOUT, 'every bundle matches its manifest'.PHP_EOL);

    exit(0);
}

fail('usage: php bin/docs-assets.php fetch [elements|scalar] | verify');
