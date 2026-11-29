<?php

use Fnematov\ScrambleLaravelData\Attributes\IgnoreResponse;
use Fnematov\ScrambleLaravelData\Contracts\ErrorClassifier;
use Fnematov\ScrambleLaravelData\Generator;
use Fnematov\ScrambleLaravelData\Scramble;
use Fnematov\ScrambleLaravelData\Support\Errors\ErrorClassification;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route as RouteFacade;

beforeEach(function () {
    app(Router::class)->middlewareGroup('limited', ['throttle:60,1']);
});

function throttleDescriberTestDocument(Closure $route, string $uri = '/limited'): array
{
    return generateForRoute($route);
}

it('documents a 429 with a required Retry-After header for a throttle that comes from a group', function () {
    $responses = throttleDescriberTestDocument(fn () => RouteFacade::get('api/limited', [ThrottleRequestsDescriberTest_Controller::class, 'show'])
        ->middleware('limited'))['paths']['/limited']['get']['responses'];

    expect($responses)->toHaveKey('429')
        ->and($responses['429']['headers']['Retry-After'])->toMatchArray([
            'required' => true,
            'schema' => ['type' => 'integer'],
        ]);
});

it('adds the header to the 429 Scramble already documents for a route throttle, once', function () {
    $responses = throttleDescriberTestDocument(fn () => RouteFacade::get('api/limited', [ThrottleRequestsDescriberTest_Controller::class, 'show'])
        ->middleware(['throttle:10,1', 'limited']))['paths']['/limited']['get']['responses'];

    expect($responses['429']['headers'])->toHaveKey('Retry-After')
        ->and(array_keys($responses['429']['headers']))->toBe(['Retry-After']);
});

it('adds the header to the error envelope response component', function () {
    config()->set('scramble.errors.classifier', ThrottleRequestsDescriberTest_Classifier::class);

    $openApi = throttleDescriberTestDocument(fn () => RouteFacade::get('api/limited', [ThrottleRequestsDescriberTest_Controller::class, 'show'])
        ->middleware('limited'));

    expect($openApi['paths']['/limited']['get']['responses']['429'])->toBe(['$ref' => '#/components/responses/too_many_requests'])
        ->and($openApi['components']['responses']['too_many_requests']['headers'])->toHaveKey('Retry-After');
});

it('leaves a route without a throttle alone', function () {
    $responses = throttleDescriberTestDocument(fn () => RouteFacade::get('api/limited', [ThrottleRequestsDescriberTest_Controller::class, 'show']))['paths']['/limited']['get']['responses'];

    expect($responses)->not->toHaveKey('429');
});

it('documents no 429 for an action that ignores it, though a group throttles it', function () {
    $responses = throttleDescriberTestDocument(fn () => RouteFacade::get('api/limited', [ThrottleRequestsDescriberTest_Controller::class, 'keys'])
        ->middleware(['throttle:10,1', 'limited']))['paths']['/limited']['get']['responses'];

    expect($responses)->not->toHaveKey('429');
});

it('documents no 429 for a route the throttle describer excepts by name or uri', function (string $pattern) {
    config()->set('scramble.throttle.except', [$pattern]);

    RouteFacade::get('api/well-known/keys', [ThrottleRequestsDescriberTest_Controller::class, 'show'])->name('keys.index')->middleware('limited');
    RouteFacade::get('api/limited', [ThrottleRequestsDescriberTest_Controller::class, 'show'])->middleware('limited');
    $config = Scramble::configure()->useConfig(config('scramble'))->routes(fn ($route) => in_array($route->uri, ['api/well-known/keys', 'api/limited'], true));
    $openApi = app(Generator::class)->generate($config)->spec(config('scramble.openapi_version'));

    expect($openApi['paths']['/well-known/keys']['get']['responses'])->not->toHaveKey('429')
        ->and($openApi['paths']['/limited']['get']['responses'])->toHaveKey('429');
})->with(['route name' => 'keys.*', 'uri' => 'api/well-known/*']);

class ThrottleRequestsDescriberTest_Controller
{
    public function show(): array
    {
        return ['ok' => true];
    }

    #[IgnoreResponse(429)]
    public function keys(): array
    {
        return ['keys' => []];
    }
}

class ThrottleRequestsDescriberTest_Classifier implements ErrorClassifier
{
    public function classify(ObjectType $exception): ?ErrorClassification
    {
        return $exception->isInstanceOf(ThrottleRequestsException::class)
            ? new ErrorClassification(429, 'too_many_requests')
            : null;
    }
}
