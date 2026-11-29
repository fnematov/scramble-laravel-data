<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

it('documents response keys under their output mapped names', function () {
    $openApi = generateForRoute(fn () => RouteFacade::get('api/mapping/show', [NameMappingTest_Controller::class, 'show']));

    expect(array_keys($openApi['components']['schemas']['NameMappingTest_PersonData']['properties']))
        ->toBe(['full_name', 'nick', 'birth_year', 'snake']);
});

it('documents a class level mapper on nested data', function () {
    $openApi = generateForRoute(fn () => RouteFacade::get('api/mapping/show', [NameMappingTest_Controller::class, 'show']));

    expect(array_keys($openApi['components']['schemas']['NameMappingTest_SnakeData']['properties']))
        ->toBe(['first_name', 'last_name']);
});

it('documents request fields under their input mapped names', function () {
    $openApi = generateForRoute(fn () => RouteFacade::post('api/mapping/store', [NameMappingTest_Controller::class, 'store']));

    $ref = $openApi['paths']['/mapping/store']['post']['requestBody']['content']['application/json']['schema']['$ref'];
    $schema = $openApi['components']['schemas'][class_basename(str_replace('/', '\\', $ref))];

    expect(array_keys($schema['properties']))->toBe(['fullName', 'nickname', 'birth_year', 'snake']);
});

it('documents query parameters under their input mapped names', function () {
    $openApi = generateForRoute(fn () => RouteFacade::get('api/mapping/search', [NameMappingTest_Controller::class, 'search']));

    expect(collect($openApi['paths']['/mapping/search']['get']['parameters'])->pluck('name')->all())
        ->toBe(['first_name', 'last_name']);
});

it('documents the global output name mapping strategy', function () {
    config()->set('data.name_mapping_strategy.output', SnakeCaseMapper::class);

    $openApi = generateForRoute(fn () => RouteFacade::get('api/mapping/plain', [NameMappingTest_Controller::class, 'plain']));

    expect(array_keys($openApi['components']['schemas']['NameMappingTest_PlainData']['properties']))
        ->toBe(['created_by']);
});

class NameMappingTest_PersonData extends Data
{
    public function __construct(
        #[MapOutputName('full_name')]
        public string $fullName,
        #[MapInputName('nickname')]
        public string $nick,
        #[MapName('birth_year')]
        public int $birthYear,
        public ?NameMappingTest_SnakeData $snake = null,
    ) {}
}

#[MapName(SnakeCaseMapper::class)]
class NameMappingTest_SnakeData extends Data
{
    public function __construct(
        public string $firstName,
        public string $lastName,
    ) {}
}

class NameMappingTest_PlainData extends Data
{
    public function __construct(
        public string $createdBy,
    ) {}
}

class NameMappingTest_Controller
{
    public function show(): NameMappingTest_PersonData
    {
        return NameMappingTest_PersonData::from([]);
    }

    public function store(NameMappingTest_PersonData $data): void {}

    public function search(NameMappingTest_SnakeData $data): NameMappingTest_SnakeData
    {
        return $data;
    }

    public function plain(): NameMappingTest_PlainData
    {
        return NameMappingTest_PlainData::from([]);
    }
}
