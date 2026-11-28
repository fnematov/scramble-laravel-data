<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;
use Symfony\Component\HttpFoundation\File\UploadedFile as SymfonyUploadedFile;

function propertyCoverageTestSchemas(string $action, string $method = 'get'): array
{
    return generateForRoute(fn () => RouteFacade::{$method}("api/coverage/{$action}", [PropertyCoverageTest_Controller::class, $action]))['components']['schemas'];
}

it('documents a text keyed map as an object of its values', function () {
    $properties = propertyCoverageTestSchemas('maps')['PropertyCoverageTest_MapsData']['properties'];

    expect($properties['byCode'])->toBe([
        'type' => 'object',
        'additionalProperties' => ['$ref' => '#/components/schemas/PropertyCoverageTest_LeafData'],
    ])->and($properties['counts'])->toBe([
        'type' => 'object',
        'additionalProperties' => ['type' => 'integer'],
    ])->and($properties['attributed'])->toBe([
        'type' => 'object',
        'additionalProperties' => ['$ref' => '#/components/schemas/PropertyCoverageTest_LeafData'],
    ]);
});

it('fails the export on a text keyed map when maps are refused', function () {
    config()->set('scramble.laravel_data.text_keyed_maps', 'fail');

    propertyCoverageTestSchemas('maps');
})->throws(LogicException::class, 'PropertyCoverageTest_MapsData::$byCode: a map keyed by text');

it('documents array shapes from the property or the constructor docblock', function () {
    $properties = propertyCoverageTestSchemas('shapes')['PropertyCoverageTest_ShapesData']['properties'];

    expect($properties['point'])->toBe([
        'type' => 'object',
        'properties' => ['x' => ['type' => 'integer'], 'label' => ['type' => ['string', 'null']]],
        'required' => ['x'],
    ])->and($properties['lines'])->toBe([
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'properties' => ['sku' => ['type' => 'string'], 'leaf' => ['$ref' => '#/components/schemas/PropertyCoverageTest_LeafData']],
            'required' => ['sku', 'leaf'],
        ],
    ])->and($properties['origin'])->toBe([
        'type' => 'object',
        'properties' => ['lat' => ['type' => 'number'], 'lng' => ['type' => 'number']],
        'required' => ['lat', 'lng'],
    ]);
});

it('documents a Symfony uploaded file as a binary string', function () {
    $properties = propertyCoverageTestSchemas('upload', 'post')['PropertyCoverageTest_UploadDataRequest']['properties'];

    expect($properties['file'])->toBe(['type' => 'string', 'format' => 'binary', 'contentMediaType' => 'application/octet-stream']);
});

it('fails the export on a property it cannot type when unresolved types are refused', function () {
    config()->set('scramble.laravel_data.unresolved_types', 'fail');

    propertyCoverageTestSchemas('untyped');
})->throws(LogicException::class, 'PropertyCoverageTest_UntypedData::$anything: the export cannot type this property');

it('keeps an untyped property by default', function () {
    expect(propertyCoverageTestSchemas('untyped')['PropertyCoverageTest_UntypedData']['properties']['anything'])
        ->toBe(['type' => 'string']);
});

it('does not check a Data that rebuilds its input before the pipeline', function () {
    config()->set('scramble.laravel_data.unresolved_types', 'fail');

    expect(propertyCoverageTestSchemas('rebuilt', 'post'))->toHaveKey('PropertyCoverageTest_RebuiltDataRequest');
});

class PropertyCoverageTest_LeafData extends Data
{
    public function __construct(public string $code) {}
}

class PropertyCoverageTest_MapsData extends Data
{
    public function __construct(
        /** @var array<string, PropertyCoverageTest_LeafData> */
        public array $byCode,
        /** @var array<string, int> */
        public array $counts,
        /** @var array<string, PropertyCoverageTest_LeafData> */
        #[DataCollectionOf(PropertyCoverageTest_LeafData::class)]
        public array $attributed,
    ) {}
}

class PropertyCoverageTest_ShapesData extends Data
{
    /**
     * @param  array{lat: float, lng: float}  $origin
     */
    public function __construct(
        /** @var array{x: int, label?: string|null} */
        public array $point,
        /** @var list<array{sku: string, leaf: PropertyCoverageTest_LeafData}> */
        public array $lines,
        public array $origin,
    ) {}
}

class PropertyCoverageTest_UploadData extends Data
{
    public function __construct(public SymfonyUploadedFile $file) {}
}

class PropertyCoverageTest_UntypedData extends Data
{
    public function __construct(public mixed $anything) {}
}

class PropertyCoverageTest_RebuiltData extends Data
{
    public function __construct(public mixed $anything = null, public string|Optional $code = new Optional) {}

    public static function prepareForPipeline(array $properties): array
    {
        return ['anything' => $properties];
    }
}

class PropertyCoverageTest_Controller
{
    public function maps(): PropertyCoverageTest_MapsData
    {
        return PropertyCoverageTest_MapsData::from([]);
    }

    public function shapes(): PropertyCoverageTest_ShapesData
    {
        return PropertyCoverageTest_ShapesData::from([]);
    }

    public function upload(PropertyCoverageTest_UploadData $data): void {}

    public function untyped(): PropertyCoverageTest_UntypedData
    {
        return PropertyCoverageTest_UntypedData::from([]);
    }

    public function rebuilt(PropertyCoverageTest_RebuiltData $data): void {}
}
