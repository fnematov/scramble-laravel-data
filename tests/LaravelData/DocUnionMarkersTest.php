<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;
use Spatie\LaravelData\Optional;

function docUnionMarkersTestSchemas(): array
{
    return json_decode(json_encode(generateForRoute(fn () => RouteFacade::post('api/doc-union-markers', [DocUnionMarkersTest_Controller::class, 'store']))), true)['components']['schemas'];
}

it('drops Optional from a docblock union, as the native type does', function () {
    $request = docUnionMarkersTestSchemas()['DocUnionMarkersTest_CompanyDataRequest'];

    expect($request['properties']['services'])->toBe([
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'properties' => ['service_code' => ['type' => 'string']],
            'required' => ['service_code'],
        ],
    ])->and($request['required'])->toContain('name')->not->toContain('services')->not->toContain('permissions');
});

it('drops Lazy from a docblock union of a response property', function () {
    $response = docUnionMarkersTestSchemas()['DocUnionMarkersTest_CompanyData'];

    expect($response['properties']['accounts'])->toBe(['type' => 'array', 'items' => ['type' => 'integer']]);
});

it('keeps null in a docblock union with Optional as nullable', function () {
    $request = docUnionMarkersTestSchemas()['DocUnionMarkersTest_CompanyDataRequest'];

    expect($request['properties']['permissions'])->toBe(['type' => ['array', 'null'], 'items' => ['type' => 'string']]);
});

class DocUnionMarkersTest_CompanyData extends Data
{
    /**
     * @param  list<array{service_code: string}>|Optional  $services
     * @param  list<string>|Optional|null  $permissions
     * @param  list<int>|Lazy  $accounts
     */
    public function __construct(
        public string $name,
        public array|Optional $services,
        public array|Optional|null $permissions,
        public array|Lazy $accounts,
    ) {}
}

class DocUnionMarkersTest_Controller
{
    public function store(DocUnionMarkersTest_CompanyData $data): DocUnionMarkersTest_CompanyData
    {
        return $data;
    }
}
