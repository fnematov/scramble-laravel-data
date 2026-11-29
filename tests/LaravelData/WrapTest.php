<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

it('wraps a response under the default wrap key of the Data class', function () {
    $openApi = generateForRoute(fn () => RouteFacade::get('api/wrap/wrapped', [WrapTest_Controller::class, 'wrapped']));

    expect($openApi['paths']['/wrap/wrapped']['get']['responses']['200']['content']['application/json']['schema'])->toBe([
        'type' => 'object',
        'properties' => ['data' => ['$ref' => '#/components/schemas/WrapTest_WrappedData']],
        'required' => ['data'],
    ]);
});

it('never wraps nested Data', function () {
    $openApi = generateForRoute(fn () => RouteFacade::get('api/wrap/wrapped', [WrapTest_Controller::class, 'wrapped']));

    expect($openApi['components']['schemas']['WrapTest_WrappedData']['properties']['child'])
        ->toBe(['$ref' => '#/components/schemas/WrapTest_PlainData']);
});

it('wraps a response under the global wrap key', function () {
    config()->set('data.wrap', 'payload');

    $openApi = generateForRoute(fn () => RouteFacade::get('api/wrap/plain', [WrapTest_Controller::class, 'plain']));

    expect($openApi['paths']['/wrap/plain']['get']['responses']['200']['content']['application/json']['schema'])->toBe([
        'type' => 'object',
        'properties' => ['payload' => ['$ref' => '#/components/schemas/WrapTest_PlainData']],
        'required' => ['payload'],
    ]);
});

it('does not wrap a response without a wrap key', function () {
    $openApi = generateForRoute(fn () => RouteFacade::get('api/wrap/plain', [WrapTest_Controller::class, 'plain']));

    expect($openApi['paths']['/wrap/plain']['get']['responses']['200']['content']['application/json']['schema'])
        ->toBe(['$ref' => '#/components/schemas/WrapTest_PlainData']);
});

class WrapTest_PlainData extends Data
{
    public function __construct(
        public string $name,
    ) {}
}

class WrapTest_WrappedData extends Data
{
    public function __construct(
        public WrapTest_PlainData $child,
    ) {}

    public function defaultWrap(): string
    {
        return 'data';
    }
}

class WrapTest_Controller
{
    public function wrapped(): WrapTest_WrappedData
    {
        return WrapTest_WrappedData::from([]);
    }

    public function plain(): WrapTest_PlainData
    {
        return WrapTest_PlainData::from([]);
    }
}
