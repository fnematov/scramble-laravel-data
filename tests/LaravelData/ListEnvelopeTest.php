<?php

use Fnematov\ScrambleLaravelData\Tests\Files\ListEnvelopes\PageResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

beforeEach(function () {
    config()->set('scramble.laravel_data.list_envelopes', [
        PageResponse::class => [
            'factory' => 'of',
            'data_arg' => 0,
            'items_key' => 'data',
            'meta_key' => 'meta',
            'meta' => [
                'current_page' => 'int',
                'total' => 'int',
                'next_cursor' => '?string',
                'unavailable' => 'string[]',
                'totals' => '?template:1',
            ],
        ],
    ]);
});

function listEnvelopeTestResponse(string $action): array
{
    $openApi = generateForRoute(fn () => RouteFacade::get("api/envelopes/{$action}", [ListEnvelopeTest_Controller::class, $action]));

    return $openApi['paths']["/envelopes/{$action}"]['get']['responses']['200'];
}

it('documents a configured list envelope from its factory call', function () {
    $response = listEnvelopeTestResponse('index');

    expect($response['description'])->toBe('Page of `ListEnvelopeTest_ItemData`')
        ->and($response['content']['application/json']['schema'])->toBe([
            'type' => 'object',
            'properties' => [
                'data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/ListEnvelopeTest_ItemData']],
                'meta' => [
                    'type' => 'object',
                    'properties' => [
                        'current_page' => ['type' => 'integer'],
                        'total' => ['type' => 'integer'],
                        'next_cursor' => ['type' => ['string', 'null']],
                        'unavailable' => ['type' => 'array', 'items' => ['type' => 'string']],
                    ],
                    'required' => ['current_page', 'total', 'next_cursor', 'unavailable'],
                ],
            ],
            'required' => ['data', 'meta'],
        ]);
});

it('documents the item and a template meta value from the return annotation', function () {
    $schema = listEnvelopeTestResponse('annotated')['content']['application/json']['schema'];

    expect($schema['properties']['data']['items'])->toBe(['$ref' => '#/components/schemas/ListEnvelopeTest_ItemData'])
        ->and($schema['properties']['meta']['properties']['totals'])->toBe([
            'anyOf' => [['$ref' => '#/components/schemas/ListEnvelopeTest_TotalsData'], ['type' => 'null']],
        ])
        ->and($schema['properties']['meta']['required'])->toContain('totals');
});

it('leaves a class without an envelope entry to the other extensions', function () {
    config()->set('scramble.laravel_data.list_envelopes', []);

    expect(listEnvelopeTestResponse('index')['content']['application/json']['schema'] ?? [])
        ->not->toHaveKey('properties.meta.properties.current_page');
});

class ListEnvelopeTest_ItemData extends Data
{
    public function __construct(public string $sku) {}
}

class ListEnvelopeTest_TotalsData extends Data
{
    public function __construct(public int $sum) {}
}

class ListEnvelopeTest_Controller
{
    public function index()
    {
        return PageResponse::of(ListEnvelopeTest_ItemData::class, new LengthAwarePaginator([], 0, 15));
    }

    /**
     * @return PageResponse<ListEnvelopeTest_ItemData, ListEnvelopeTest_TotalsData>
     */
    public function annotated(): PageResponse
    {
        return PageResponse::of(ListEnvelopeTest_ItemData::class, new LengthAwarePaginator([], 0, 15));
    }
}
