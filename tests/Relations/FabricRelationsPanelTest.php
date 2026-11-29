<?php

use Fnematov\ScrambleLaravelData\CacheableGenerator;
use Fnematov\ScrambleLaravelData\Scramble;

function fabricRelationsPanelTestRender(array $spec): string
{
    config()->set('scramble.dev_tools.enabled', false);
    config()->set('scramble.ui.assets.fabric.source', 'cdn');
    config()->set('scramble.ui.csp_nonce', fn () => 'n0nce');
    Scramble::configure()->useConfig(config('scramble'));
    $config = Scramble::getGeneratorConfig(Scramble::DEFAULT_API);

    return view('scramble::fabric', [
        'spec' => $spec,
        'config' => $config,
        'result' => app(CacheableGenerator::class)->generate($config),
    ])->render();
}

it('renders a relations panel when the document has relations', function () {
    $html = fabricRelationsPanelTestRender(['paths' => ['/orders' => ['post' => [
        'operationId' => 'orders.store',
        'x-relations' => ['next' => [['operationId' => 'orders.show']]],
    ]]]]);

    expect($html)
        ->toContain('<aside id="scramble-relations"')
        ->toContain('<style nonce="n0nce">#scramble-relations')
        ->toContain('scrambleRelationsPanel(')
        ->toContain("link.href = '#operations/' + encodeURIComponent(entry.operationId)");
});

it('renders no relations panel for a document without relations', function () {
    expect(fabricRelationsPanelTestRender(['paths' => ['/orders' => ['get' => ['operationId' => 'orders.index']]]]))
        ->not->toContain('scramble-relations');
});
