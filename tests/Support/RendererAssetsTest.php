<?php

use Fnematov\ScrambleLaravelData\CacheableGenerator;
use Fnematov\ScrambleLaravelData\Scramble;
use Fnematov\ScrambleLaravelData\ScrambleServiceProvider;
use Fnematov\ScrambleLaravelData\Support\DocsAssets;
use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;

beforeEach(function () {
    $this->publicPath = sys_get_temp_dir().'/scramble-renderers-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($this->publicPath);
    app()->usePublicPath($this->publicPath);
});

afterEach(function () {
    File::deleteDirectory($this->publicPath);
});

function rendererAssetsTestRender(string $renderer): string
{
    config()->set('scramble.dev_tools.enabled', false);
    config()->set('scramble.renderer', $renderer);
    Scramble::configure()->useConfig(config('scramble'));
    $config = Scramble::getGeneratorConfig(Scramble::DEFAULT_API);

    return view($config->renderer()->view, [
        'spec' => ['openapi' => '3.1.0'],
        'config' => $config,
        'result' => app(CacheableGenerator::class)->generate($config),
    ])->render();
}

function rendererAssetsTestPublish(string $publicPath, string $bundle): void
{
    File::copyDirectory(DocsAssets::distPath($bundle), $publicPath.'/'.DocsAssets::publicDirectory($bundle));
}

/**
 * @return list<string>
 */
function rendererAssetsTestTags(string $html): array
{
    preg_match_all('/<(?:script|style|link)\b[^>]*>/', $html, $matches);

    return $matches[0];
}

it('ships files whose hashes match the manifest and the pinned CDN defaults', function (string $bundle) {
    $manifest = DocsAssets::manifest($bundle);

    foreach ($manifest['files'] as $name => $file) {
        $path = DocsAssets::distPath($bundle).'/'.$file['file'];

        expect(hash_file('sha256', $path))->toBe($file['sha256'])
            ->and('sha384-'.base64_encode(hash_file('sha384', $path, true)))->toBe($file['integrity'])
            ->and($file['file'])->toContain(substr($file['sha256'], 0, 8))
            ->and(DocsAssets::DEFAULTS[$bundle][$name])->toBe(['url' => $file['cdn'], 'integrity' => $file['integrity']]);
    }

    foreach ($manifest['license_files'] as $license => $file) {
        expect(hash_file('sha256', DocsAssets::distPath($bundle).'/'.$license))->toBe($file['sha256']);
    }
})->with(['elements', 'scalar']);

it('keeps the license of each bundled viewer', function (string $bundle, string $license, string $text) {
    expect(DocsAssets::manifest($bundle)['license'])->toBe($license)
        ->and(file_get_contents(DocsAssets::distPath($bundle).'/LICENSE'))->toContain($text);
})->with([
    'elements' => ['elements', 'Apache-2.0', 'Apache License'],
    'scalar' => ['scalar', 'MIT', 'MIT License'],
]);

it('publishes each bundle under its own tag and all of them under scramble-assets', function () {
    foreach (DocsAssets::BUNDLES as $bundle) {
        $paths = ServiceProvider::pathsToPublish(ScrambleServiceProvider::class, "scramble-{$bundle}-assets");

        expect(array_keys($paths))->toBe([DocsAssets::distPath($bundle)])
            ->and($paths[DocsAssets::distPath($bundle)])->toEndWith("/public/vendor/scramble/{$bundle}");
    }

    expect(ServiceProvider::pathsToPublish(ScrambleServiceProvider::class, 'scramble-assets'))
        ->toHaveKeys(array_map(DocsAssets::distPath(...), DocsAssets::BUNDLES))
        ->toHaveCount(3);
});

it('copies every bundle to the public directory with vendor:publish', function () {
    $targets = ServiceProvider::pathsToPublish(ScrambleServiceProvider::class, 'scramble-assets');

    try {
        $this->artisan('vendor:publish', ['--tag' => 'scramble-assets', '--force' => true])->assertSuccessful();

        foreach ($targets as $source => $target) {
            foreach (File::files($source) as $file) {
                expect(hash_file('sha256', $target.'/'.$file->getFilename()))->toBe(hash_file('sha256', $file->getPathname()));
            }
        }
    } finally {
        array_map(File::deleteDirectory(...), $targets);
    }
});

it('loads only the published local files, with integrity and the nonce', function (string $renderer) {
    rendererAssetsTestPublish($this->publicPath, $renderer);
    config()->set('scramble.ui.csp_nonce', 'r3nder');

    $html = rendererAssetsTestRender($renderer);

    foreach (DocsAssets::manifest($renderer)['files'] as $file) {
        expect($html)->toContain('"'.asset('vendor/scramble/'.$renderer.'/'.$file['file']).'" integrity="'.$file['integrity'].'" crossorigin="anonymous" nonce="r3nder"');
    }

    $tags = rendererAssetsTestTags($html);

    expect($tags)->not->toBeEmpty()
        ->each->toContain('nonce="r3nder"')
        ->and($html)->not->toContain('unpkg.com')
        ->not->toContain('jsdelivr')
        ->not->toContain('scalar.com')
        ->not->toContain('style="');
})->with(['elements', 'scalar']);

it('says how to publish the bundle while it is missing', function (string $renderer) {
    expect(rendererAssetsTestRender($renderer))
        ->toContain("php artisan vendor:publish --tag=scramble-{$renderer}-assets")
        ->not->toContain('<script src=');
})->with(['elements', 'scalar']);

it('loads the pinned CDN copy when the CDN is chosen', function (string $renderer) {
    config()->set("scramble.ui.assets.{$renderer}.source", 'cdn');

    $html = rendererAssetsTestRender($renderer);

    foreach (DocsAssets::DEFAULTS[$renderer] as $asset) {
        expect($html)->toContain('"'.$asset['url'].'" integrity="'.$asset['integrity'].'" crossorigin="anonymous"');
    }

    expect($html)->not->toContain('vendor:publish');
})->with(['elements', 'scalar']);

it('configures Scalar with no proxy, telemetry, agent, MCP or remote fonts', function () {
    rendererAssetsTestPublish($this->publicPath, 'scalar');
    config()->set('scramble.renderer', 'scalar');
    Scramble::configure()->useConfig(config('scramble'));
    $options = Scramble::getGeneratorConfig(Scramble::DEFAULT_API)->renderer()->all();

    expect($options)->not->toHaveKey('proxyUrl')
        ->not->toHaveKey('cdn')
        ->and($options['telemetry'])->toBeFalse()
        ->and($options['withDefaultFonts'])->toBeFalse()
        ->and($options['agent'])->toBe(['disabled' => true])
        ->and($options['mcp'])->toBe(['disabled' => true])
        ->and($options['showDeveloperTools'])->toBe('never')
        ->and(rendererAssetsTestRender('scalar'))->not->toContain('proxy');
});
