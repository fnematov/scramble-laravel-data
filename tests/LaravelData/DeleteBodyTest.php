<?php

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

class DeleteBodyTest_ReauthenticationData extends Data
{
    public function __construct(
        public string $password,
    ) {}
}

class DeleteBodyTest_Controller
{
    public function destroy(string $session, DeleteBodyTest_ReauthenticationData $data): void {}
}
