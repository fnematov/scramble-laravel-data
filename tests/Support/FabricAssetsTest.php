<?php

use Fnematov\ScrambleLaravelData\CacheableGenerator;
use Fnematov\ScrambleLaravelData\Scramble;
use Fnematov\ScrambleLaravelData\ScrambleServiceProvider;
use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;

beforeEach(function () {
    $this->publicPath = sys_get_temp_dir().'/scramble-fabric-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($this->publicPath);
    app()->usePublicPath($this->publicPath);

    $this->distPath = realpath(__DIR__.'/../../resources/dist/fabric');
    $this->manifest = json_decode(file_get_contents($this->distPath.'/manifest.json'), true);
});

afterEach(function () {
    File::deleteDirectory($this->publicPath);
});

function fabricAssetsTestRender(): string
{
    config()->set('scramble.dev_tools.enabled', false);
    Scramble::configure()->useConfig(config('scramble'));
    $config = Scramble::getGeneratorConfig(Scramble::DEFAULT_API);

    return view('scramble::fabric', [
        'spec' => [],
        'config' => $config,
        'result' => app(CacheableGenerator::class)->generate($config),
    ])->render();
}

function fabricAssetsTestPublish(string $distPath, string $publicPath): void
{
    File::copyDirectory($distPath, $publicPath.'/vendor/scramble/fabric');
}

it('ships a bundle whose hashes match its manifest', function () {
    $bundle = $this->distPath.'/'.$this->manifest['file'];

    expect(hash_file('sha256', $bundle))->toBe($this->manifest['sha256'])
        ->and('sha384-'.base64_encode(hash_file('sha384', $bundle, true)))->toBe($this->manifest['integrity'])
        ->and($this->manifest['file'])->toBe('fabric-'.substr($this->manifest['sha256'], 0, 8).'.js');
});

it('publishes the bundle under the scramble-fabric-assets tag', function () {
    $paths = ServiceProvider::pathsToPublish(ScrambleServiceProvider::class, 'scramble-fabric-assets');

    expect(array_keys($paths))->toBe([$this->distPath])
        ->and($paths[$this->distPath])->toEndWith('/public/vendor/scramble/fabric');
});

it('loads the published bundle with its integrity', function () {
    fabricAssetsTestPublish($this->distPath, $this->publicPath);

    expect(fabricAssetsTestRender())
        ->toContain('src="'.asset('vendor/scramble/fabric/'.$this->manifest['file']).'" integrity="'.$this->manifest['integrity'].'" crossorigin="anonymous"')
        ->not->toContain('fabric-preview.pages.dev');
});

it('puts the CSP nonce on the bundle, the init script and the style', function () {
    fabricAssetsTestPublish($this->distPath, $this->publicPath);
    config()->set('scramble.ui.csp_nonce', 'fabric-nonce');

    $html = fabricAssetsTestRender();

    expect(substr_count($html, 'nonce="fabric-nonce"'))->toBe(3)
        ->and($html)->not->toContain('<script>')
        ->not->toContain('<style>');
});

it('says how to publish the bundle when it is missing', function () {
    expect(fabricAssetsTestRender())
        ->toContain('php artisan vendor:publish --tag=scramble-fabric-assets')
        ->not->toContain('<script src=');
});

it('loads the upstream preview build when the CDN is chosen', function () {
    config()->set('scramble.ui.assets.fabric.source', 'cdn');

    expect(fabricAssetsTestRender())
        ->toContain('<script src="https://main.fabric-preview.pages.dev/fabric.js"></script>')
        ->not->toContain('vendor:publish');
});
