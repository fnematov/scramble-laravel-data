<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

function preparedInputTestResult(): mixed
{
    return generateForRoute(fn () => RouteFacade::post('api/prepared', [PreparedInputTest_Controller::class, 'store']), result: true);
}

it('never types the request fields of a Data that rebuilds its input from its properties', function () {
    $spec = json_decode(json_encode(preparedInputTestResult()->spec(config('scramble.openapi_version'))), true);
    $schema = $spec['components']['schemas']['PreparedInputTest_DataRequest'] ?? [];

    expect($schema['properties'] ?? [])->toBe([])
        ->and(json_encode($spec))->not->toContain('internal_id');
});

it('warns that the request fields of a Data that rebuilds its input cannot be read', function () {
    $warnings = preparedInputTestResult()->diagnostics()->map(fn ($diagnostic) => $diagnostic->message())->values()->all();

    expect($warnings)->toContain('PreparedInputTest_Data rebuilds its input in prepareForPipeline(), so its request fields are not its properties and are left undocumented; document the request body explicitly');
});

it('still types the response of a Data that rebuilds its input', function () {
    $spec = json_decode(json_encode(generateForRoute(fn () => RouteFacade::get('api/prepared', [PreparedInputTest_Controller::class, 'show']))), true);

    expect($spec['components']['schemas']['PreparedInputTest_Data']['properties']['rows']['items']['properties'])->toHaveKey('internal_id');
});

class PreparedInputTest_Data extends Data
{
    /**
     * @param  list<array{internal_id: string}>  $rows
     */
    public function __construct(public array $rows) {}

    public static function prepareForPipeline(array $properties): array
    {
        return $properties;
    }
}

class PreparedInputTest_Controller
{
    public function store(PreparedInputTest_Data $data): void {}

    public function show(): PreparedInputTest_Data
    {
        return new PreparedInputTest_Data([]);
    }
}
