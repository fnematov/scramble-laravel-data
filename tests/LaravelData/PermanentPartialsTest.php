<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;

function permanentPartialsTestSchema(string $action): array
{
    $schemas = generateForRoute(fn () => RouteFacade::get("api/partials/{$action}", [PermanentPartialsTest_Controller::class, $action]))['components']['schemas'];

    return $schemas[array_key_first(array_filter($schemas, fn ($key) => str_starts_with($key, 'PermanentPartialsTest_'.ucfirst($action)), ARRAY_FILTER_USE_KEY))];
}

it('leaves out of the response the properties exceptProperties() removes', function () {
    expect(array_keys(permanentPartialsTestSchema('except')['properties']))->toBe(['id', 'name']);
});

it('keeps only the properties onlyProperties() names', function () {
    $schema = permanentPartialsTestSchema('only');

    expect(array_keys($schema['properties']))->toBe(['id', 'secret_free'])
        ->and($schema['required'])->toBe(['id', 'secret_free']);
});

it('keeps a lazy property excludeProperties() excludes optional even when it is included by default', function () {
    expect(permanentPartialsTestSchema('exclude')['required'])->toBe(['id']);
});

it('ignores a nested partial path, which does not remove a top-level property', function () {
    expect(array_keys(permanentPartialsTestSchema('nested')['properties']))->toBe(['id', 'name']);
});

class PermanentPartialsTest_ExceptData extends Data
{
    public function __construct(public int $id, public string $name, public string $internal_note) {}

    protected function exceptProperties(): array
    {
        return ['internal_note'];
    }
}

class PermanentPartialsTest_OnlyData extends Data
{
    public function __construct(public int $id, public string $secret_free, public string $token) {}

    protected function onlyProperties(): array
    {
        return ['id', 'secret_free' => true];
    }
}

class PermanentPartialsTest_ExcludeData extends Data
{
    public function __construct(public int $id, public Lazy|string $summary) {}

    protected function includeProperties(): array
    {
        return ['summary'];
    }

    protected function excludeProperties(): array
    {
        return ['summary'];
    }
}

class PermanentPartialsTest_NestedData extends Data
{
    public function __construct(public int $id, public string $name) {}

    protected function exceptProperties(): array
    {
        return ['name.first'];
    }
}

class PermanentPartialsTest_Controller
{
    public function except(): PermanentPartialsTest_ExceptData
    {
        return PermanentPartialsTest_ExceptData::from([]);
    }

    public function only(): PermanentPartialsTest_OnlyData
    {
        return PermanentPartialsTest_OnlyData::from([]);
    }

    public function exclude(): PermanentPartialsTest_ExcludeData
    {
        return PermanentPartialsTest_ExcludeData::from([]);
    }

    public function nested(): PermanentPartialsTest_NestedData
    {
        return PermanentPartialsTest_NestedData::from([]);
    }
}
