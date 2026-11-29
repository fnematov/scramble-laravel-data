<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\FromRouteParameter;
use Spatie\LaravelData\Attributes\FromRouteParameterProperty;
use Spatie\LaravelData\Data;

function fromRouteParameterTestRequest(): array
{
    $openApi = generateForRoute(fn () => RouteFacade::put('api/teams/{team}/members/{member}', [FromRouteParameterTest_Controller::class, 'update']));

    return $openApi['components']['schemas']['FromRouteParameterTest_DataRequest'];
}

it('leaves a property filled from a route parameter out of the request body', function () {
    $schema = fromRouteParameterTestRequest();

    expect(array_keys($schema['properties']))->toBe(['role', 'member_id'])
        ->and($schema['required'])->toBe(['role']);
});

it('keeps a property the body may override optional', function () {
    expect(fromRouteParameterTestRequest()['properties']['member_id'])->toBe(['type' => 'integer']);
});

class FromRouteParameterTest_Data extends Data
{
    public function __construct(
        #[FromRouteParameter('team')]
        public int $team_id,
        public string $role,
        #[FromRouteParameterProperty('member', 'id', replaceWhenPresentInPayload: false)]
        public int $member_id,
    ) {}
}

class FromRouteParameterTest_Controller
{
    public function update(string $team, string $member, FromRouteParameterTest_Data $data): void {}
}
