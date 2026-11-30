<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\Computed;
use Spatie\LaravelData\Data;

function requestSemanticsTestOperation(string $action): array
{
    return generateForRoute(fn () => RouteFacade::post("api/semantics/{$action}", [RequestSemanticsTest_Controller::class, $action]));
}

it('leaves a computed property out of the request', function () {
    $openApi = requestSemanticsTestOperation('store');

    expect(array_keys($openApi['components']['schemas']['RequestSemanticsTest_PersonDataRequest']['properties']))
        ->toBe(['first', 'last']);
});

it('keeps a computed property in the response', function () {
    $openApi = requestSemanticsTestOperation('store');

    expect($openApi['components']['schemas']['RequestSemanticsTest_PersonData']['properties'])->toHaveKey('full');
});

it('sends a request Data with a file as multipart form data', function () {
    $openApi = requestSemanticsTestOperation('upload');

    expect(array_keys($openApi['paths']['/semantics/upload']['post']['requestBody']['content']))->toBe(['multipart/form-data']);
});

class RequestSemanticsTest_PersonData extends Data
{
    #[Computed]
    public string $full;

    public function __construct(public string $first, public string $last)
    {
        $this->full = "{$first} {$last}";
    }
}

class RequestSemanticsTest_AvatarData extends Data
{
    public function __construct(public string $caption, public UploadedFile $file) {}
}

class RequestSemanticsTest_Controller
{
    public function store(RequestSemanticsTest_PersonData $data): RequestSemanticsTest_PersonData
    {
        return $data;
    }

    public function upload(RequestSemanticsTest_AvatarData $data): void {}
}
