<?php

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
}
