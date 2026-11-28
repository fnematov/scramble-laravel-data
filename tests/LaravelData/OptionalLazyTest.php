<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;
use Spatie\LaravelData\Optional;

it('types an optional property and leaves it out of required', function () {
    $schema = generateForRoute(fn () => RouteFacade::get('api/optional/show', [OptionalLazyTest_Controller::class, 'show']))['components']['schemas']['OptionalLazyTest_ProfileData'];

    expect($schema['properties']['nick'])->toBe(['type' => 'string'])
        ->and($schema['properties']['age'])->toBe(['type' => ['integer', 'null']])
        ->and($schema['required'])->toBe(['id']);
});

it('types a lazy property as its data reference and leaves it out of required', function () {
    $schema = generateForRoute(fn () => RouteFacade::get('api/optional/show', [OptionalLazyTest_Controller::class, 'show']))['components']['schemas']['OptionalLazyTest_ProfileData'];

    expect($schema['properties']['owner'])->toBe(['$ref' => '#/components/schemas/OptionalLazyTest_OwnerData'])
        ->and($schema['properties']['label'])->toBe(['type' => 'string']);
});

it('does not require an optional request field', function () {
    $operation = generateForRoute(fn () => RouteFacade::get('api/optional/search', [OptionalLazyTest_Controller::class, 'search']))['paths']['/optional/search']['get'];

    expect(collect($operation['parameters'])->mapWithKeys(fn ($p) => [$p['name'] => $p['required'] ?? false])->all())
        ->toEqual(['id' => true, 'nick' => false, 'age' => false, 'owner' => false, 'label' => false]);
});

class OptionalLazyTest_OwnerData extends Data
{
    public function __construct(
        public string $name,
    ) {}
}

class OptionalLazyTest_ProfileData extends Data
{
    public function __construct(
        public int $id,
        public string|Optional $nick,
        public int|Optional|null $age,
        public Lazy|OptionalLazyTest_OwnerData $owner,
        public Lazy|Optional|string $label,
    ) {}
}

class OptionalLazyTest_Controller
{
    public function show(): OptionalLazyTest_ProfileData
    {
        return OptionalLazyTest_ProfileData::from([]);
    }

    public function search(OptionalLazyTest_ProfileData $data): void {}
}
