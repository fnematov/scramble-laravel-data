<?php

use Fnematov\ScrambleLaravelData\Attributes\QueryParametersFrom;
use Fnematov\ScrambleLaravelData\Attributes\RequestBody;
use Fnematov\ScrambleLaravelData\GeneratorConfig;
use Fnematov\ScrambleLaravelData\OpenApiContext;
use Fnematov\ScrambleLaravelData\Support\Generator\OpenApi;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\DeclaredRequestDataExtension;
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

it('documents the body a Data argument declares on its class instead of its own schema', function () {
    $openApi = generateForRoute(fn () => RouteFacade::post('api/rows', [DeclaredRequestDataTest_Controller::class, 'rows']));

    expect($openApi['paths']['/rows']['post']['requestBody']['content'])->toBe([
        'multipart/form-data' => ['schema' => ['$ref' => '#/components/schemas/DeclaredRequestDataTest_ImportDataRequest']],
    ])
        ->and($openApi['components']['schemas'] ?? [])->not->toHaveKey('DeclaredRequestDataTest_RowsInputRequest');
});

it('lets the action override the body its Data argument declares', function () {
    $openApi = generateForRoute(fn () => RouteFacade::post('api/rows/json', [DeclaredRequestDataTest_Controller::class, 'rowsAsJson']));

    expect(array_keys($openApi['paths']['/rows/json']['post']['requestBody']['content']))->toBe(['application/json']);
});

it('documents the query parameters a Data argument declares on its class', function () {
    $operation = generateForRoute(fn () => RouteFacade::get('api/rows', [DeclaredRequestDataTest_Controller::class, 'search']))['paths']['/rows']['get'];

    expect(collect($operation['parameters'])->pluck('name')->all())->toBe(['status', 'from']);
});

it('documents what a class declares for an operation an extension builds', function () {
    $transformer = app(TypeTransformer::class, ['context' => new OpenApiContext(new OpenApi('3.1.0'), new GeneratorConfig)]);
    $operation = new Operation('post');
    $declared = DeclaredRequestDataExtension::documentDeclaredOn($operation, DeclaredRequestDataTest_RowsInput::class, $transformer);

    expect($declared)->toBeTrue()
        ->and(array_keys($operation->requestBodyObject->content))->toBe(['multipart/form-data'])
        ->and(DeclaredRequestDataExtension::documentDeclaredOn(new Operation('post'), DeclaredRequestDataTest_BulkData::class, $transformer))->toBeFalse();
});

#[RequestBody(DeclaredRequestDataTest_ImportData::class, contentType: 'multipart/form-data')]
class DeclaredRequestDataTest_RowsInput extends Data
{
    /**
     * @param  list<string>  $rows
     */
    public function __construct(
        public array $rows,
    ) {}
}

#[QueryParametersFrom(DeclaredRequestDataTest_FilterData::class)]
class DeclaredRequestDataTest_SearchInput extends Data
{
    public function __construct(
        public string $term,
    ) {}
}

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

    public function rows(DeclaredRequestDataTest_RowsInput $input): void {}

    #[RequestBody(DeclaredRequestDataTest_BulkData::class)]
    public function rowsAsJson(DeclaredRequestDataTest_RowsInput $input): void {}

    public function search(DeclaredRequestDataTest_SearchInput $input): void {}
}
