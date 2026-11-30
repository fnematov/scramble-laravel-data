<?php

use Fnematov\ScrambleLaravelData\Contracts\ArgumentDescriber;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\Parameter;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\StringType;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Illuminate\Support\Facades\Route as RouteFacade;

beforeEach(function () {
    config()->set('scramble.argument_describers', [
        ArgumentDescriberTest_ExpectedVersion::class => ArgumentDescriberTest_VersionDescriber::class,
    ]);
});

function argumentDescriberTestOperation(string $action): array
{
    return generateForRoute(fn () => RouteFacade::patch('api/arguments/{id}', [ArgumentDescriberTest_Controller::class, $action]))['paths']['/arguments/{id}']['patch'];
}

it('describes a controller argument of a registered class', function () {
    $operation = argumentDescriberTestOperation('update');

    expect(collect($operation['parameters'])->firstWhere('name', 'If-Match'))->toMatchArray(['in' => 'header', 'description' => 'version'])
        ->and($operation['responses'])->toHaveKey('409');
});

it('describes an argument whose class extends the registered one', function () {
    expect(collect(argumentDescriberTestOperation('updateStrict')['parameters'])->pluck('name'))->toContain('If-Match');
});

it('leaves an action without the argument alone', function () {
    expect(collect(argumentDescriberTestOperation('touch')['parameters'])->pluck('name'))->not->toContain('If-Match');
});

class ArgumentDescriberTest_ExpectedVersion {}

class ArgumentDescriberTest_StrictExpectedVersion extends ArgumentDescriberTest_ExpectedVersion {}

class ArgumentDescriberTest_VersionDescriber implements ArgumentDescriber
{
    public function describe(Operation $operation, RouteInfo $routeInfo, ReflectionParameter $parameter): void
    {
        $operation->addParameters([
            Parameter::make('If-Match', 'header')->setSchema(Schema::fromType(new StringType))->description($parameter->getName()),
        ]);
        $operation->addResponseOnce(Response::json(409, 'Stale update', new StringType));
    }
}

class ArgumentDescriberTest_Controller
{
    public function update(int $id, ArgumentDescriberTest_ExpectedVersion $version): array
    {
        return [];
    }

    public function updateStrict(int $id, ArgumentDescriberTest_StrictExpectedVersion $version): array
    {
        return [];
    }

    public function touch(int $id): array
    {
        return [];
    }
}
