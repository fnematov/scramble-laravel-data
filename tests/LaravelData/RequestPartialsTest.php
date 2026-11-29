<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;
use Spatie\LaravelData\Lazy;

function requestPartialsTestParameters(string $action): array
{
    $openApi = generateForRoute(fn () => RouteFacade::get("api/partials/{$action}", [RequestPartialsTest_Controller::class, $action]));

    return collect($openApi['paths']["/partials/{$action}"]['get']['parameters'] ?? [])->keyBy('name')->all();
}

it('documents the partials a Data allows from the request', function () {
    $parameters = requestPartialsTestParameters('show');

    expect($parameters['include'])->toEqual([
        'name' => 'include',
        'in' => 'query',
        'description' => 'Comma-separated lazy properties to include in the response.',
        'schema' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['owner', 'tags']]],
        'style' => 'form',
        'explode' => false,
    ])
        ->and($parameters['except']['schema'])->toBe(['type' => 'array', 'items' => ['type' => 'string']]);
});

it('leaves out the partials a Data does not allow', function () {
    expect(requestPartialsTestParameters('show'))->not->toHaveKeys(['exclude', 'only']);
});

it('documents the partials of a collection response from its item Data', function () {
    expect(requestPartialsTestParameters('index'))->toHaveKeys(['include', 'except']);
});

it('adds no partial parameter for a Data that allows none', function () {
    expect(requestPartialsTestParameters('plain'))->toBe([]);
});

class RequestPartialsTest_OwnerData extends Data
{
    public function __construct(public string $name) {}
}

class RequestPartialsTest_PostData extends Data
{
    public function __construct(
        public int $id,
        public Lazy|RequestPartialsTest_OwnerData $owner,
        /** @var Lazy|array<int, string> */
        public Lazy|array $tags,
    ) {}

    public static function allowedRequestIncludes(): ?array
    {
        return ['owner', 'tags'];
    }

    public static function allowedRequestExcept(): ?array
    {
        return null;
    }
}

class RequestPartialsTest_PlainData extends Data
{
    public function __construct(public int $id) {}
}

class RequestPartialsTest_Controller
{
    public function show(): RequestPartialsTest_PostData
    {
        return RequestPartialsTest_PostData::from([]);
    }

    /**
     * @return DataCollection<int, RequestPartialsTest_PostData>
     */
    public function index(): DataCollection
    {
        return RequestPartialsTest_PostData::collect([], DataCollection::class);
    }

    public function plain(): RequestPartialsTest_PlainData
    {
        return RequestPartialsTest_PlainData::from([]);
    }
}
