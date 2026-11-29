<?php

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

it('documents the Data of a DELETE route as a request body', function () {
    $openApi = generateForRoute(fn () => RouteFacade::delete('api/sessions/{session}', [DeleteBodyTest_Controller::class, 'destroy']));
    $operation = $openApi['paths']['/sessions/{session}']['delete'];

    expect(collect($operation['parameters'])->pluck('in')->unique()->values()->all())->toBe(['path'])
        ->and($operation['requestBody']['content']['application/json']['schema'])
        ->toBe(['$ref' => '#/components/schemas/DeleteBodyTest_ReauthenticationDataRequest'])
        ->and(array_keys($openApi['components']['schemas']['DeleteBodyTest_ReauthenticationDataRequest']['properties']))
        ->toBe(['password']);
});

it('documents the FormRequest of a DELETE route as a request body', function () {
    $openApi = generateForRoute(fn () => RouteFacade::delete('api/sessions/{session}', [DeleteBodyTest_Controller::class, 'destroyWithFormRequest']));
    $operation = $openApi['paths']['/sessions/{session}']['delete'];

    expect(collect($operation['parameters'])->pluck('in')->unique()->values()->all())->toBe(['path'])
        ->and($operation['requestBody']['content']['application/json']['schema'])
        ->toBe(['$ref' => '#/components/schemas/DeleteBodyTest_ReauthenticationRequest'])
        ->and(array_keys($openApi['components']['schemas']['DeleteBodyTest_ReauthenticationRequest']['properties']))
        ->toBe(['password']);
});

it('documents the rules of an inline validate() call on a DELETE route as a request body', function () {
    $openApi = generateForRoute(fn () => RouteFacade::delete('api/sessions/{session}', [DeleteBodyTest_Controller::class, 'destroyWithValidate']));
    $operation = $openApi['paths']['/sessions/{session}']['delete'];

    expect(collect($operation['parameters'])->pluck('in')->unique()->values()->all())->toBe(['path'])
        ->and(array_keys($operation['requestBody']['content']['application/json']['schema']['properties']))
        ->toBe(['password']);
});

it('documents DELETE rules as query parameters when scramble.delete_body is query', function (string $action) {
    config()->set('scramble.delete_body', 'query');

    $openApi = generateForRoute(fn () => RouteFacade::delete('api/sessions/{session}', [DeleteBodyTest_Controller::class, $action]));
    $operation = $openApi['paths']['/sessions/{session}']['delete'];

    expect($operation)->not->toHaveKey('requestBody')
        ->and(collect($operation['parameters'])->firstWhere('name', 'password')['in'])->toBe('query');
})->with(['destroy', 'destroyWithFormRequest', 'destroyWithValidate']);

class DeleteBodyTest_ReauthenticationData extends Data
{
    public function __construct(
        public string $password,
    ) {}
}

class DeleteBodyTest_ReauthenticationRequest extends FormRequest
{
    public function rules(): array
    {
        return ['password' => ['required', 'string']];
    }
}

class DeleteBodyTest_Controller
{
    public function destroy(string $session, DeleteBodyTest_ReauthenticationData $data): void {}

    public function destroyWithFormRequest(string $session, DeleteBodyTest_ReauthenticationRequest $request): void {}

    public function destroyWithValidate(string $session, Request $request): void
    {
        $request->validate(['password' => ['required', 'string']]);
    }
}
