<?php

use Fnematov\ScrambleLaravelData\Contracts\ExampleProvider;
use Fnematov\ScrambleLaravelData\Support\Examples\ExampleContext;
use Fnematov\ScrambleLaravelData\Tests\Files\LaravelData\Examples\PlanData;
use Fnematov\ScrambleLaravelData\Tests\Files\LaravelData\Examples\RoleData;
use Fnematov\ScrambleLaravelData\Tests\Files\LaravelData\Examples\TariffController;
use Fnematov\ScrambleLaravelData\Tests\Files\LaravelData\Examples\TariffData;
use Illuminate\Support\Facades\Route as RouteFacade;

beforeEach(function () {
    require_once __DIR__.'/../Files/LaravelData/Examples/TariffFixtures.php';

    ExampleContextClassTest_RecordingProvider::$contexts = [];
    config()->set('scramble.examples.providers', [ExampleContextClassTest_RecordingProvider::class]);
});

/**
 * @return array{string|null, string|null}
 */
function exampleContextClassTestFind(string $location, string $component, string $path): array
{
    $context = collect(ExampleContextClassTest_RecordingProvider::$contexts)
        ->first(fn (ExampleContext $c) => $c->location === $location && $c->component === $component && $c->path === $path);

    expect($context)->not->toBeNull("no {$location} context for {$component}.{$path}");

    return [$context->class, $context->component];
}

it('gives a namespaced Data component property its class and component name, response and request', function () {
    generateForRoute(fn () => RouteFacade::post('api/example-context/tariffs', [TariffController::class, 'store']));

    expect(exampleContextClassTestFind('component', 'TariffData', 'name'))->toBe([TariffData::class, 'TariffData'])
        ->and(exampleContextClassTestFind('component', 'RoleData', 'name'))->toBe([RoleData::class, 'RoleData'])
        ->and(exampleContextClassTestFind('component', 'TariffDataRequest', 'name'))->toBe([TariffData::class, 'TariffDataRequest'])
        ->and(exampleContextClassTestFind('component', 'RoleDataRequest', 'name'))->toBe([RoleData::class, 'RoleDataRequest']);
});

it('resolves the class of a component renamed by SchemaName', function () {
    generateForRoute(fn () => RouteFacade::post('api/example-context/plans', [TariffController::class, 'plan']));

    expect(exampleContextClassTestFind('component', 'Plan', 'name'))->toBe([PlanData::class, 'Plan'])
        ->and(exampleContextClassTestFind('component', 'NewPlan', 'name'))->toBe([PlanData::class, 'NewPlan']);
});

it('leaves class and component null outside a component', function () {
    generateForRoute(fn () => RouteFacade::get('api/example-context/inline', fn () => ['total' => 1]));

    $inline = collect(ExampleContextClassTest_RecordingProvider::$contexts)->first(fn (ExampleContext $c) => $c->location === 'response');

    expect($inline)->not->toBeNull()
        ->and($inline->class)->toBeNull()
        ->and($inline->component)->toBeNull();
});

class ExampleContextClassTest_RecordingProvider implements ExampleProvider
{
    /** @var list<ExampleContext> */
    public static array $contexts = [];

    public function example(ExampleContext $context): mixed
    {
        self::$contexts[] = $context;

        return null;
    }
}
