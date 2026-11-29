<?php

use Fnematov\ScrambleLaravelData\Attributes\QueryParametersFrom;
use Fnematov\ScrambleLaravelData\Attributes\RequestBody;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

it('documents a request body a Data class declares through #[RequestBody], one per content type', function () {
    $openApi = generateForRoute(fn () => RouteFacade::post('api/imports', [DeclaredRequestDataTest_Controller::class, 'import']));
    $body = $openApi['paths']['/imports']['post']['requestBody'];

    expect($body['required'])->toBeTrue()
        ->and($body['content'])->toBe([
            'multipart/form-data' => ['schema' => ['$ref' => '#/components/schemas/DeclaredRequestDataTest_ImportDataRequest']],
            'application/json' => ['schema' => ['$ref' => '#/components/schemas/DeclaredRequestDataTest_BulkDataRequest']],
        ])
        ->and($openApi['components']['schemas']['DeclaredRequestDataTest_ImportDataRequest']['properties']['file'])
        ->toMatchArray(['type' => 'string', 'format' => 'binary']);
});

it('replaces the body Scramble inferred from the action', function () {
    $openApi = generateForRoute(fn () => RouteFacade::post('api/imports/replace', [DeclaredRequestDataTest_Controller::class, 'replace']));

    expect(array_keys($openApi['paths']['/imports/replace']['post']['requestBody']['content']))->toBe(['multipart/form-data']);
});

it('documents query parameters a Data class declares through #[QueryParametersFrom]', function () {
    $operation = generateForRoute(fn () => RouteFacade::get('api/exports', [DeclaredRequestDataTest_Controller::class, 'export']))['paths']['/exports']['get'];
    $parameters = collect($operation['parameters'])->keyBy('name');

    expect($parameters->keys()->all())->toBe(['status', 'from'])
        ->and($parameters['status'])->toMatchArray(['in' => 'query', 'required' => true])
        ->and($parameters['from'])->toMatchArray(['in' => 'query'])
        ->and($parameters['from'])->not->toHaveKey('required')
        ->and($operation)->not->toHaveKey('requestBody');
});

class DeclaredRequestDataTest_ImportData extends Data
{
    public function __construct(
        public UploadedFile $file,
    ) {}
}

class DeclaredRequestDataTest_BulkData extends Data
{
    /**
     * @param  list<int>  $ids
     */
    public function __construct(
        public array $ids,
    ) {}
}

class DeclaredRequestDataTest_FilterData extends Data
{
    public function __construct(
        public string $status,
        public ?string $from = null,
    ) {}
}

class DeclaredRequestDataTest_Controller
{
    #[RequestBody(DeclaredRequestDataTest_ImportData::class, contentType: 'multipart/form-data')]
    #[RequestBody(DeclaredRequestDataTest_BulkData::class)]
    public function import(Request $request): void {}

    #[RequestBody(DeclaredRequestDataTest_ImportData::class, contentType: 'multipart/form-data')]
    public function replace(DeclaredRequestDataTest_BulkData $data): void {}

    #[QueryParametersFrom(DeclaredRequestDataTest_FilterData::class)]
    public function export(Request $request): void {}
}
