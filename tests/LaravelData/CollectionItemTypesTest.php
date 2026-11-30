<?php

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;

beforeEach(function () {
    $this->schemas = generateForRoute(fn () => RouteFacade::get('api/items/show', [CollectionItemTypesTest_Controller::class, 'show']))['components']['schemas'];
});

it('types the items of a DataCollectionOf collection', function () {
    expect($this->schemas['CollectionItemTypesTest_BasketData']['properties']['collected'])->toBe([
        'type' => ['array', 'null'],
        'items' => ['$ref' => '#/components/schemas/CollectionItemTypesTest_ItemData'],
    ]);
});

it('types the items of a list annotated array', function () {
    expect($this->schemas['CollectionItemTypesTest_BasketData']['properties']['listed'])->toBe([
        'type' => 'array',
        'items' => ['$ref' => '#/components/schemas/CollectionItemTypesTest_ItemData'],
    ]);
});

it('types the items of an annotated Collection', function () {
    expect($this->schemas['CollectionItemTypesTest_BasketData']['properties']['keyed'])->toBe([
        'type' => ['array', 'null'],
        'items' => ['$ref' => '#/components/schemas/CollectionItemTypesTest_ItemData'],
    ])->and($this->schemas['CollectionItemTypesTest_BasketData']['properties']['unkeyed'])->toBe([
        'type' => 'array',
        'items' => ['$ref' => '#/components/schemas/CollectionItemTypesTest_ItemData'],
    ]);
});

it('types the items of a scalar list', function () {
    expect($this->schemas['CollectionItemTypesTest_BasketData']['properties']['ids'])->toBe([
        'type' => 'array',
        'items' => ['type' => 'integer'],
    ])->and($this->schemas['CollectionItemTypesTest_BasketData']['properties']['names'])->toBe([
        'type' => 'array',
        'items' => ['type' => 'string'],
    ]);
});

it('references a self-referencing item', function () {
    expect($this->schemas['CollectionItemTypesTest_NodeData']['properties']['children'])->toBe([
        'type' => 'array',
        'items' => ['$ref' => '#/components/schemas/CollectionItemTypesTest_NodeData'],
    ]);
});

it('references a self-referencing request item', function () {
    $schemas = generateForRoute(fn () => RouteFacade::post('api/items/store', [CollectionItemTypesTest_Controller::class, 'store']))['components']['schemas'];

    expect($schemas['CollectionItemTypesTest_NodeDataRequest']['properties'])->toBe([
        'name' => ['type' => 'string'],
        'children' => [
            'type' => 'array',
            'items' => ['$ref' => '#/components/schemas/CollectionItemTypesTest_NodeDataRequest'],
        ],
    ]);
});

class CollectionItemTypesTest_ItemData extends Data
{
    public function __construct(
        public string $sku,
    ) {}
}

class CollectionItemTypesTest_NodeData extends Data
{
    public function __construct(
        public string $name,
        /** @var CollectionItemTypesTest_NodeData[] */
        public array $children,
    ) {}
}

class CollectionItemTypesTest_BasketData extends Data
{
    public function __construct(
        #[DataCollectionOf(CollectionItemTypesTest_ItemData::class)]
        public ?DataCollection $collected,
        /** @var list<CollectionItemTypesTest_ItemData> */
        public array $listed,
        /** @var Collection<int, CollectionItemTypesTest_ItemData> */
        public ?Collection $keyed,
        /** @var Collection<CollectionItemTypesTest_ItemData> */
        public Collection $unkeyed,
        /** @var list<int> */
        public array $ids,
        /** @var array<int, string> */
        public array $names,
        public CollectionItemTypesTest_NodeData $tree,
    ) {}
}

class CollectionItemTypesTest_Controller
{
    public function show(): CollectionItemTypesTest_BasketData
    {
        return CollectionItemTypesTest_BasketData::from([]);
    }

    public function store(CollectionItemTypesTest_NodeData $data): void {}
}
