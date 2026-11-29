<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\WithCast;
use Spatie\LaravelData\Attributes\WithTransformer;
use Spatie\LaravelData\Casts\Cast;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Support\Creation\CreationContext;
use Spatie\LaravelData\Support\DataProperty;
use Spatie\LaravelData\Support\Transformation\TransformationContext;
use Spatie\LaravelData\Transformers\Transformer;

function unitEnumTestDocument(string $action, string $method = 'get', bool $result = false): mixed
{
    return generateForRoute(fn () => RouteFacade::{$method}("api/unit-enum/{$action}", [UnitEnumTest_Controller::class, $action]), $result);
}

it('documents a unit enum laravel-data transforms as a string enum of its case names', function () {
    $properties = unitEnumTestDocument('transformed')['components']['schemas']['UnitEnumTest_TransformedData']['properties'];

    expect($properties['size'])->toBe(['type' => 'string', 'enum' => ['Small', 'Large']])
        ->and($properties['maybe'])->toBe(['type' => ['string', 'null'], 'enum' => ['Small', 'Large', null]]);
});

it('documents a unit enum laravel-data casts from the request as a string enum of its case names', function () {
    $properties = unitEnumTestDocument('cast', 'post')['components']['schemas']['UnitEnumTest_CastDataRequest']['properties'];

    expect($properties['size'])->toBe(['type' => 'string', 'enum' => ['Small', 'Large']]);
});

it('documents a unit enum laravel-data cannot send as any value, not as an object, and warns', function () {
    $result = unitEnumTestDocument('plain', result: true);
    $schema = $result->spec(config('scramble.openapi_version'))['components']['schemas']['UnitEnumTest_PlainData']['properties']['size'];
    $warnings = $result->diagnostics()->map(fn ($diagnostic) => $diagnostic->message())->values()->all();

    expect(json_encode($schema))->toBe('{}')
        ->and($warnings)->toContain('UnitEnumTest_PlainData::$size: laravel-data cannot send the unit enum UnitEnumTest_Size without a transformer (it has no value to serialise); declare #[WithTransformer] or a data.transformers entry for it')
        ->and($warnings)->toContain('UnitEnumTest_PlainData::$fallback: laravel-data cannot send the unit enum UnitEnumTest_Size without a transformer (it has no value to serialise); declare #[WithTransformer] or a data.transformers entry for it');
});

it('fails the export on a unit enum laravel-data cannot send when unresolved types are refused', function () {
    config()->set('scramble.laravel_data.unresolved_types', 'fail');

    unitEnumTestDocument('plain');
})->throws(LogicException::class, 'UnitEnumTest_PlainData::$size: laravel-data cannot send the unit enum UnitEnumTest_Size');

it('documents a unit enum with a global transformer as a string enum of its case names', function () {
    config()->set('data.transformers', [...config('data.transformers'), UnitEnum::class => UnitEnumTest_NameTransformer::class]);

    expect(unitEnumTestDocument('plain')['components']['schemas']['UnitEnumTest_PlainData']['properties']['size'])
        ->toBe(['type' => 'string', 'enum' => ['Small', 'Large']]);
});

enum UnitEnumTest_Size
{
    case Small;
    case Large;
}

class UnitEnumTest_NameTransformer implements Transformer
{
    public function transform(DataProperty $property, mixed $value, TransformationContext $context): string
    {
        return $value->name;
    }
}

class UnitEnumTest_NameCast implements Cast
{
    public function cast(DataProperty $property, mixed $value, array $properties, CreationContext $context): UnitEnumTest_Size
    {
        return constant(UnitEnumTest_Size::class.'::'.$value);
    }
}

class UnitEnumTest_TransformedData extends Data
{
    public function __construct(
        #[WithTransformer(UnitEnumTest_NameTransformer::class)]
        public UnitEnumTest_Size $size,
        #[WithTransformer(UnitEnumTest_NameTransformer::class)]
        public ?UnitEnumTest_Size $maybe,
    ) {}
}

class UnitEnumTest_CastData extends Data
{
    public function __construct(
        #[WithCast(UnitEnumTest_NameCast::class)]
        public UnitEnumTest_Size $size,
    ) {}
}

class UnitEnumTest_PlainData extends Data
{
    public function __construct(
        public UnitEnumTest_Size $size,
        public UnitEnumTest_Size $fallback,
    ) {}
}

class UnitEnumTest_Controller
{
    public function transformed(): UnitEnumTest_TransformedData
    {
        return UnitEnumTest_TransformedData::from([]);
    }

    public function cast(UnitEnumTest_CastData $data): void {}

    public function plain(): UnitEnumTest_PlainData
    {
        return UnitEnumTest_PlainData::from([]);
    }
}
