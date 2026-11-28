<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route as RouteFacade;

beforeEach(function () {
    config()->set('scramble.global_parameters', [
        [
            'name' => 'Accept-Language',
            'in' => 'header',
            'description' => 'Language of the messages.',
            'schema' => ['type' => 'string', 'enum' => ['uz', 'ru'], 'default' => 'uz'],
        ],
    ]);
    config()->set('scramble.global_response_headers', [
        'X-Request-Id' => ['description' => 'Correlation id of the request.', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']],
    ]);
});

function globalParametersTestDocument(): array
{
    return generateForRoute(fn () => RouteFacade::get('api/globals', [GlobalParametersTest_Controller::class, 'show']));
}

it('adds a global parameter to every operation', function () {
    $operation = globalParametersTestDocument()['paths']['/globals']['get'];

    expect(collect($operation['parameters'])->firstWhere('name', 'Accept-Language'))->toBe([
        'name' => 'Accept-Language',
        'in' => 'header',
        'description' => 'Language of the messages.',
        'schema' => ['type' => 'string', 'enum' => ['uz', 'ru'], 'default' => 'uz'],
    ]);
});

it('adds a global response header to inline and component responses', function () {
    $openApi = globalParametersTestDocument();
    $header = ['description' => 'Correlation id of the request.', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']];

    expect($openApi['paths']['/globals']['get']['responses']['200']['headers']['X-Request-Id'])->toBe($header)
        ->and(collect($openApi['components']['responses'])->first()['headers']['X-Request-Id'])->toBe($header);
});

it('keeps a parameter the operation already documents', function () {
    config()->set('scramble.global_parameters', [
        ['name' => 'locale', 'in' => 'query', 'description' => 'global', 'schema' => ['type' => 'string']],
    ]);

    $parameters = collect(globalParametersTestDocument()['paths']['/globals']['get']['parameters'])->where('name', 'locale');

    expect($parameters)->toHaveCount(1)
        ->and($parameters->first()['description'] ?? null)->not->toBe('global');
});

class GlobalParametersTest_Controller
{
    public function show(Illuminate\Http\Request $request, int $mode)
    {
        $request->validate(['locale' => 'string']);

        if ($mode === 1) {
            throw new AuthorizationException;
        }

        return ['ok' => true];
    }
}
