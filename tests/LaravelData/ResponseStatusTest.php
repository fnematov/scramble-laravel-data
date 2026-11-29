<?php

use Fnematov\ScrambleLaravelData\Attributes\ResponseStatus;
use Fnematov\ScrambleLaravelData\Contracts\ResponseStatusResolver;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

it('documents a Data returned from a POST route as 201', function () {
    $responses = generateForRoute(fn () => RouteFacade::post('api/status/store', [ResponseStatusTest_Controller::class, 'store']))['paths']['/status/store']['post']['responses'];

    expect($responses)->toHaveKey('201')
        ->and($responses)->not->toHaveKey('200')
        ->and($responses['201']['content']['application/json']['schema'])
        ->toBe(['$ref' => '#/components/schemas/ResponseStatusTest_TicketData']);
});

it('documents a Data returned from a non-POST route as 200', function () {
    $responses = generateForRoute(fn () => RouteFacade::put('api/status/update', [ResponseStatusTest_Controller::class, 'store']))['paths']['/status/update']['put']['responses'];

    expect($responses)->toHaveKey('200')->and($responses)->not->toHaveKey('201');
});

it('keeps 200 for a Data that overrides its response status', function () {
    $responses = generateForRoute(fn () => RouteFacade::post('api/status/custom', [ResponseStatusTest_Controller::class, 'custom']))['paths']['/status/custom']['post']['responses'];

    expect($responses)->toHaveKey('200')->and($responses)->not->toHaveKey('201');
});

class ResponseStatusTest_TicketData extends Data
{
    public function __construct(
        public string $code,
    ) {}
}

class ResponseStatusTest_CustomStatusData extends Data
{
    public function __construct(
        public string $code,
    ) {}

    protected function calculateResponseStatus(Request $request): int
    {
        return 200;
    }
}

class ResponseStatusTest_Controller
{
    public function store(): ResponseStatusTest_TicketData
    {
        return ResponseStatusTest_TicketData::from([]);
    }

    public function custom(): ResponseStatusTest_CustomStatusData
    {
        return ResponseStatusTest_CustomStatusData::from([]);
    }

    public function accepted(): ResponseStatusTest_AcceptedData
    {
        return ResponseStatusTest_AcceptedData::from([]);
    }

    #[ResponseStatus(202)]
    public function queued(): ResponseStatusTest_TicketData
    {
        return ResponseStatusTest_TicketData::from([]);
    }
}

it('documents the status a Data class declares with #[ResponseStatus]', function () {
    $responses = generateForRoute(fn () => RouteFacade::post('api/status/accepted', [ResponseStatusTest_Controller::class, 'accepted']))['paths']['/status/accepted']['post']['responses'];

    expect($responses)->toHaveKey('202')->and($responses)->not->toHaveKeys(['200', '201']);
});

it('lets #[ResponseStatus] on the controller method set the status', function () {
    $responses = generateForRoute(fn () => RouteFacade::post('api/status/queued', [ResponseStatusTest_Controller::class, 'queued']))['paths']['/status/queued']['post']['responses'];

    expect($responses)->toHaveKey('202')->and($responses)->not->toHaveKeys(['200', '201']);
});

it('asks the configured status resolver with the status found so far', function () {
    config()->set('scramble.laravel_data.status_resolver', ResponseStatusTest_Resolver::class);

    $resolved = generateForRoute(fn () => RouteFacade::put('api/status/resolved', [ResponseStatusTest_Controller::class, 'store']))['paths']['/status/resolved']['put']['responses'];
    $kept = generateForRoute(fn () => RouteFacade::post('api/status/kept', [ResponseStatusTest_Controller::class, 'store']))['paths']['/status/kept']['post']['responses'];

    expect($resolved)->toHaveKey('202')->and($resolved)->not->toHaveKey('200')
        ->and($kept)->toHaveKey('201');
});

#[ResponseStatus(202)]
class ResponseStatusTest_AcceptedData extends Data
{
    public function __construct(
        public string $code,
    ) {}
}

class ResponseStatusTest_Resolver implements ResponseStatusResolver
{
    public function resolve(string $dataClass, RouteInfo $routeInfo, int $status): ?int
    {
        return strtolower($routeInfo->method) === 'put' && $status === 200 ? 202 : null;
    }
}
