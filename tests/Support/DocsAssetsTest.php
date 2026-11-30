<?php

use Fnematov\ScrambleLaravelData\CacheableGenerator;
use Fnematov\ScrambleLaravelData\Scramble;
use Illuminate\Http\Request;

beforeEach(function () {
    config()->set('scramble.ui.assets.elements.source', 'cdn');
});

function docsAssetsTestRender(string $view): string
{
    config()->set('scramble.dev_tools.enabled', false);
    Scramble::configure()->useConfig(config('scramble'));
    $config = Scramble::getGeneratorConfig(Scramble::DEFAULT_API);

    return view($view, [
        'spec' => [],
        'config' => $config,
        'result' => app(CacheableGenerator::class)->generate($config),
    ])->render();
}

class DocsAssetsTest_Nonce
{
    public function __invoke(Request $request): string
    {
        return 'nonce-from-class';
    }
}

class DocsAssetsTest_StaticNonce
{
    public static function nonce(Request $request): string
    {
        return 'nonce-from-static';
    }
}

it('pins the Elements CDN assets with subresource integrity', function () {
    $html = docsAssetsTestRender('scramble::docs');

    expect($html)
        ->toContain('src="https://unpkg.com/@stoplight/elements@8.4.2/web-components.min.js" integrity="sha384-JQMvMNVvV8QXHXbrUyttKUojmPo2SI/3ztEsfv2seW/Gdqh8uvfVZSc/8rpCSYP4" crossorigin="anonymous"')
        ->toContain('href="https://unpkg.com/@stoplight/elements@8.4.2/styles.min.css" integrity="sha384-4SEI8azIKLxyKQW9QIuPrsJaVzrXaKHhlf82/u3KR1Cw5T9lYqsgzg+4MWygH2N2" crossorigin="anonymous"');
});

it('lets the config replace an asset url and integrity', function () {
    config()->set('scramble.ui.assets.elements.script', ['url' => '/self-hosted/elements.js', 'integrity' => 'sha384-abc']);

    expect(docsAssetsTestRender('scramble::docs'))
        ->toContain('src="/self-hosted/elements.js" integrity="sha384-abc" crossorigin="anonymous"')
        ->toContain('href="https://unpkg.com/@stoplight/elements@8.4.2/styles.min.css"');
});

it('puts the configured CSP nonce on every inline script', function (mixed $nonce, string $expected) {
    config()->set('scramble.ui.csp_nonce', $nonce);

    $html = docsAssetsTestRender('scramble::docs');

    expect(substr_count($html, '<script>'))->toBe(0)
        ->and(substr_count($html, "<script nonce=\"{$expected}\">"))->toBe(2);
})->with([
    'a literal' => ['literal-nonce', 'literal-nonce'],
    'an invokable class' => [DocsAssetsTest_Nonce::class, 'nonce-from-class'],
    'a static callable' => [[DocsAssetsTest_StaticNonce::class, 'nonce'], 'nonce-from-static'],
]);

it('renders no nonce attribute without a nonce', function () {
    expect(docsAssetsTestRender('scramble::docs'))->not->toContain('nonce=');
});
