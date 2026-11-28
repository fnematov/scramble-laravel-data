<?php

use Fnematov\ScrambleLaravelData\Contracts\MiddlewareDescriber;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\Parameter;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\StringType;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route as RouteFacade;

beforeEach(function () {
    config()->set('scramble.middleware_describers', [
        MiddlewareDescriberTest_Idempotency::class => MiddlewareDescriberTest_IdempotencyDescriber::class,
        'locked' => MiddlewareDescriberTest_LockedDescriber::class,
    ]);

    app(Router::class)->aliasMiddleware('locked', MiddlewareDescriberTest_Locked::class);
    app(Router::class)->middlewareGroup('writes', [MiddlewareDescriberTest_Idempotency::class]);
});

function middlewareDescriberTestOperation(Closure $route, string $method = 'post', string $uri = '/describers'): array
{
    return generateForRoute($route)['paths'][$uri][$method];
}

it('describes a middleware registered on the route by class', function () {
    $operation = middlewareDescriberTestOperation(fn () => RouteFacade::post('api/describers', [MiddlewareDescriberTest_Controller::class, 'store'])
        ->middleware(MiddlewareDescriberTest_Idempotency::class));

    expect(collect($operation['parameters'])->firstWhere('name', 'Idempotency-Key'))->toMatchArray(['in' => 'header', 'required' => true]);
});

it('describes a middleware that comes from a group', function () {
    $operation = middlewareDescriberTestOperation(fn () => RouteFacade::post('api/describers', [MiddlewareDescriberTest_Controller::class, 'store'])
        ->middleware('writes'));

    expect(collect($operation['parameters'])->pluck('name'))->toContain('Idempotency-Key');
});

it('describes a middleware registered by alias and hands it its parameters', function () {
    $operation = middlewareDescriberTestOperation(fn () => RouteFacade::post('api/describers', [MiddlewareDescriberTest_Controller::class, 'store'])
        ->middleware('locked:3,minutes'));

    expect($operation['responses']['423']['description'])->toBe('Locked after 3 minutes');
});

it('leaves a route without the middleware alone', function () {
    $operation = middlewareDescriberTestOperation(fn () => RouteFacade::post('api/describers', [MiddlewareDescriberTest_Controller::class, 'store']));

    expect($operation['parameters'] ?? [])->toBeEmpty()
        ->and($operation['responses'])->not->toHaveKey('423');
});

class MiddlewareDescriberTest_Idempotency
{
    public function handle($request, Closure $next)
    {
        return $next($request);
    }
}

class MiddlewareDescriberTest_Locked
{
    public function handle($request, Closure $next, string $count = '1', string $unit = 'minutes')
    {
        return $next($request);
    }
}

class MiddlewareDescriberTest_IdempotencyDescriber implements MiddlewareDescriber
{
    public function describe(Operation $operation, RouteInfo $routeInfo, array $parameters): void
    {
        $operation->addParameters([
            Parameter::make('Idempotency-Key', 'header')->setSchema(Schema::fromType(new StringType))->required(true),
        ]);
    }
}

class MiddlewareDescriberTest_LockedDescriber implements MiddlewareDescriber
{
    public function __construct(private TypeTransformer $transformer) {}

    public function describe(Operation $operation, RouteInfo $routeInfo, array $parameters): void
    {
        $operation->addResponseOnce(Response::json(423, "Locked after {$parameters[0]} {$parameters[1]}", new StringType));
    }
}

class MiddlewareDescriberTest_Controller
{
    public function store(): array
    {
        return [];
    }
}
