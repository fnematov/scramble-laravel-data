<?php

use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\CursorPaginatedDataCollection;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;
use Spatie\LaravelData\PaginatedDataCollection;

function collectTestResponse(string $action): array
{
    $openApi = generateForRoute(fn () => RouteFacade::get("api/collect/{$action}", [CollectTest_Controller::class, $action]));

    return $openApi['paths']["/collect/{$action}"]['get']['responses']['200']['content']['application/json']['schema'];
}

it('documents collect() into a DataCollection as an array of items', function () {
    expect(collectTestResponse('dataCollection'))->toBe([
        'type' => 'array',
        'items' => ['$ref' => '#/components/schemas/CollectTest_ItemData'],
    ]);
});

it('documents collect() of an array as an array of items', function () {
    expect(collectTestResponse('plainArray'))->toBe([
        'type' => 'array',
        'items' => ['$ref' => '#/components/schemas/CollectTest_ItemData'],
    ]);
});

it('documents collect() into a PaginatedDataCollection as laravel-data sends it', function () {
    $schema = collectTestResponse('paginated');

    expect($schema['required'])->toBe(['data', 'links', 'meta'])
        ->and($schema['properties']['data'])->toBe([
            'type' => 'array',
            'items' => ['$ref' => '#/components/schemas/CollectTest_ItemData'],
        ])
        ->and(array_keys($schema['properties']['links']['items']['properties']))->toBe(['url', 'label', 'active'])
        ->and(array_keys($schema['properties']['meta']['properties']))->toBe([
            'current_page', 'first_page_url', 'from', 'last_page', 'last_page_url', 'next_page_url',
            'path', 'per_page', 'prev_page_url', 'to', 'total',
        ]);
});

it('documents collect() into a CursorPaginatedDataCollection with cursor meta', function () {
    $schema = collectTestResponse('cursor');

    expect($schema['properties']['data']['items'])->toBe(['$ref' => '#/components/schemas/CollectTest_ItemData'])
        ->and(array_keys($schema['properties']['meta']['properties']))->toBe([
            'path', 'per_page', 'next_cursor', 'next_page_url', 'prev_cursor', 'prev_page_url',
        ]);
});

it('documents collect() of a paginator as the Laravel paginator', function () {
    $schema = collectTestResponse('paginator');

    expect($schema['properties']['data'])->toBe([
        'type' => 'array',
        'items' => ['$ref' => '#/components/schemas/CollectTest_ItemData'],
    ])->and($schema['properties'])->toHaveKeys(['current_page', 'total', 'per_page']);
});

it('documents a nested PaginatedDataCollection property as the paginated envelope', function () {
    $openApi = generateForRoute(fn () => RouteFacade::get('api/collect/page', [CollectTest_Controller::class, 'page']));

    $property = $openApi['components']['schemas']['CollectTest_PageData']['properties']['items'];

    expect($property['required'])->toBe(['data', 'links', 'meta'])
        ->and($property['properties']['data']['items'])->toBe(['$ref' => '#/components/schemas/CollectTest_ItemData']);
});

class CollectTest_PageData extends Data
{
    public function __construct(
        #[DataCollectionOf(CollectTest_ItemData::class)]
        public PaginatedDataCollection $items,
    ) {}
}

class CollectTest_ItemData extends Data
{
    public function __construct(
        public string $sku,
    ) {}
}

class CollectTest_Controller
{
    public function dataCollection()
    {
        return CollectTest_ItemData::collect([], DataCollection::class);
    }

    public function plainArray()
    {
        return CollectTest_ItemData::collect([]);
    }

    public function paginated()
    {
        return CollectTest_ItemData::collect(new LengthAwarePaginator([], 0, 15), PaginatedDataCollection::class);
    }

    public function cursor()
    {
        return CollectTest_ItemData::collect(new CursorPaginator([], 15), CursorPaginatedDataCollection::class);
    }

    public function page(): CollectTest_PageData
    {
        return CollectTest_PageData::from([]);
    }

    public function paginator()
    {
        return CollectTest_ItemData::collect(new LengthAwarePaginator([], 0, 15));
    }
}
