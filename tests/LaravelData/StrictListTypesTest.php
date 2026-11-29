<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;

function strictListTypesTestSchemas(string $action): array
{
    return generateForRoute(fn () => RouteFacade::get("api/strict-lists/{$action}", [StrictListTypesTest_Controller::class, $action]))['components']['schemas'];
}

it('fails the export on a lazy list whose element type is written nowhere when unresolved types are refused', function () {
    config()->set('scramble.laravel_data.unresolved_types', 'fail');

    strictListTypesTestSchemas('lazy');
})->throws(LogicException::class, 'StrictListTypesTest_LazyListData::$items: the export cannot type this property');

it('fails the export on a plain list whose element type is written nowhere when unresolved types are refused', function () {
    config()->set('scramble.laravel_data.unresolved_types', 'fail');

    strictListTypesTestSchemas('plain');
})->throws(LogicException::class, 'StrictListTypesTest_PlainListData::$items: the export cannot type this property');

it('keeps an untyped list by default', function () {
    expect(strictListTypesTestSchemas('lazy')['StrictListTypesTest_LazyListData']['properties']['items']['type'])->toBe('array');
});

class StrictListTypesTest_LazyListData extends Data
{
    public function __construct(
        public int $id,
        public Lazy|array $items,
    ) {}
}

class StrictListTypesTest_PlainListData extends Data
{
    public function __construct(
        public array $items,
    ) {}
}

class StrictListTypesTest_Controller
{
    public function lazy(): StrictListTypesTest_LazyListData
    {
        return StrictListTypesTest_LazyListData::from([]);
    }

    public function plain(): StrictListTypesTest_PlainListData
    {
        return StrictListTypesTest_PlainListData::from([]);
    }
}
