<?php

use Fnematov\ScrambleLaravelData\CacheableGenerator;
use Fnematov\ScrambleLaravelData\Scramble;
use Fnematov\ScrambleLaravelData\Support\Relations\RelationsPanel;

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

function fabricRelationsPanelTestSpec(): array
{
    return [
        'paths' => [
            '/orders' => [
                'get' => ['operationId' => 'orders.index'],
                'post' => [
                    'operationId' => 'orders.store',
                    'x-relations' => ['next' => [['operationId' => 'orders.show', 'why' => 'Open it']]],
                    'responses' => ['201' => [
                        'description' => 'Created',
                        'links' => [
                            'orders.show' => ['operationId' => 'orders.show'],
                            'audit' => ['$ref' => '#/components/links/Audit'],
                        ],
                    ]],
                ],
            ],
            '/orders/{order}' => [
                'get' => [
                    'operationId' => 'orders.show',
                    'x-relations' => ['input_from' => [['field' => 'order', 'operationId' => 'orders.store', 'path' => 'data.id']]],
                ],
                'delete' => [
                    'x-relations' => ['before' => [['operationId' => 'orders.show']]],
                ],
            ],
        ],
        'components' => ['links' => ['Audit' => ['operationId' => 'audit.index', 'description' => 'Its audit trail']]],
    ];
}

it('indexes each operation by its Fabric route id with only its own relations and links', function () {
    expect(RelationsPanel::operations(fabricRelationsPanelTestSpec()))->toBe([
        'orders.store' => [
            'label' => 'POST /orders',
            'relations' => ['next' => [['operationId' => 'orders.show', 'why' => 'Open it']]],
            'links' => [
                ['name' => 'orders.show', 'status' => '201', 'operationId' => 'orders.show'],
                ['name' => 'audit', 'status' => '201', 'operationId' => 'audit.index', 'description' => 'Its audit trail'],
            ],
        ],
        'orders.show' => [
            'label' => 'GET /orders/{order}',
            'relations' => ['input_from' => [['field' => 'order', 'operationId' => 'orders.store', 'path' => 'data.id']]],
            'links' => [],
        ],
        'delete--orders-order' => [
            'label' => 'DELETE /orders/{order}',
            'relations' => ['before' => [['operationId' => 'orders.show']]],
            'links' => [],
        ],
    ]);
});

it('renders a panel that follows the open operation instead of listing the whole document', function () {
    $html = fabricRelationsPanelTestRender(fabricRelationsPanelTestSpec());

    expect($html)
        ->toContain('<aside id="scramble-relations" aria-label="Endpoint relations" hidden')
        ->toContain('<style nonce="n0nce">#scramble-relations')
        ->toContain('scrambleRelationsPanel(')
        ->toContain('"orders.store":{"label":"POST /orders"')
        ->toContain("const anchor = '#operations\/';")
        ->toContain('route.startsWith(anchor)')
        ->toContain("window.addEventListener('hashchange'")
        ->toContain('history.pushState')
        ->toContain('link.href = anchor + encodeURIComponent(operationId)')
        ->not->toContain('specificationString), document')
        ->not->toContain('"orders.index"');
});

it('renders no relations panel for a document without relations', function () {
    expect(fabricRelationsPanelTestRender(['paths' => ['/orders' => ['get' => ['operationId' => 'orders.index']]]]))
        ->not->toContain('scramble-relations');
});
