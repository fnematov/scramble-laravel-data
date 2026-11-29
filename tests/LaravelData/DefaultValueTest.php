<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

it('requires a defaulted property in the response, which always sends it', function () {
    $schema = generateForRoute(fn () => RouteFacade::get('api/defaults/show', [DefaultValueTest_Controller::class, 'show']))['components']['schemas']['DefaultValueTest_PageData'];

    expect($schema['required'])->toBe(['query', 'perPage', 'fullName']);
});

it('documents the default value of a promoted property', function () {
    $schema = generateForRoute(fn () => RouteFacade::get('api/defaults/show', [DefaultValueTest_Controller::class, 'show']))['components']['schemas']['DefaultValueTest_PageData'];

    expect($schema['properties']['perPage'])->toBe(['type' => 'integer', 'default' => 15])
        ->and($schema['properties']['fullName'])->toBe(['type' => 'string', 'default' => '']);
});

it('does not require a query parameter with a default value', function () {
    $operation = generateForRoute(fn () => RouteFacade::get('api/defaults/search', [DefaultValueTest_Controller::class, 'search']))['paths']['/defaults/search']['get'];

    expect(collect($operation['parameters'])->mapWithKeys(fn ($p) => [$p['name'] => $p['required'] ?? false])->all())
        ->toEqual(['query' => true, 'perPage' => false, 'fullName' => false]);
});

class DefaultValueTest_PageData extends Data
{
    public function __construct(
        public string $query,
        public int $perPage = 15,
        public string $fullName = '',
    ) {}
}

class DefaultValueTest_Controller
{
    public function show(): DefaultValueTest_PageData
    {
        return DefaultValueTest_PageData::from([]);
    }

    public function search(DefaultValueTest_PageData $data): void {}
}
