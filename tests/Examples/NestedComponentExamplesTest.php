<?php

use Fnematov\ScrambleLaravelData\Support\Examples\GenericExampleProvider;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

beforeEach(function () {
    config()->set('scramble.examples.providers', [GenericExampleProvider::class]);
});

it('rebuilds a component example from nested component examples that are already realistic', function () {
    $schemas = json_decode(json_encode(generateForRoute(fn () => RouteFacade::get('api/nested-examples', [NestedComponentExamplesTest_Controller::class, 'show']))['components']['schemas']), true);

    expect($schemas['NestedComponentExamplesTest_ParentData']['examples'][0])->toBe([
        'name' => 'Acme',
        'child' => [
            'legal_name' => 'Acme LLC',
            'grandchild' => ['city' => 'Tashkent'],
        ],
    ])
        ->and($schemas['NestedComponentExamplesTest_ChildData']['examples'][0]['grandchild'])->toBe(['city' => 'Tashkent'])
        ->and($schemas['NestedComponentExamplesTest_GrandchildData']['examples'][0])->toBe(['city' => 'Tashkent']);
});

class NestedComponentExamplesTest_GrandchildData extends Data
{
    public function __construct(
        public string $city,
    ) {}
}

class NestedComponentExamplesTest_ChildData extends Data
{
    public function __construct(
        public string $legal_name,
        public NestedComponentExamplesTest_GrandchildData $grandchild,
    ) {}
}

class NestedComponentExamplesTest_ParentData extends Data
{
    public function __construct(
        public string $name,
        public NestedComponentExamplesTest_ChildData $child,
    ) {}
}

class NestedComponentExamplesTest_Controller
{
    public function show(): NestedComponentExamplesTest_ParentData
    {
        return NestedComponentExamplesTest_ParentData::from([]);
    }
}
