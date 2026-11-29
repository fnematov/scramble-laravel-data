<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

function dataValidationResponseTestResponses(string $method, string $action): array
{
    $openApi = generateForRoute(fn () => RouteFacade::{$method}("api/validated/{$action}", [DataValidationResponseTest_Controller::class, $action]));

    return $openApi['paths']["/validated/{$action}"][$method]['responses'];
}

it('documents the 422 laravel-data answers when a request Data fails validation', function () {
    $responses = dataValidationResponseTestResponses('post', 'store');

    expect($responses)->toHaveKey(422)
        ->and($responses[422])->toBe(['$ref' => '#/components/responses/ValidationException']);
});

it('documents the 422 for a Data read from the query string too', function () {
    expect(dataValidationResponseTestResponses('get', 'index'))->toHaveKey(422);
});

it('documents no 422 for a route that takes no request Data', function () {
    expect(dataValidationResponseTestResponses('get', 'plain'))->not->toHaveKey(422);
});

class DataValidationResponseTest_Data extends Data
{
    public function __construct(public string $name) {}
}

class DataValidationResponseTest_Controller
{
    public function store(DataValidationResponseTest_Data $data): void {}

    public function index(DataValidationResponseTest_Data $data): void {}

    public function plain(): void {}
}
