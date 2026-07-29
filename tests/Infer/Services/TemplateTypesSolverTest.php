<?php

namespace Fnematov\ScrambleLaravelData\Tests\Infer\Services;

use Fnematov\ScrambleLaravelData\Infer\DefinitionBuilders\FunctionLikeReflectionDefinitionBuilder;
use Fnematov\ScrambleLaravelData\Infer\Scope\GlobalScope;
use Fnematov\ScrambleLaravelData\Infer\Services\ReferenceTypeResolver;
use Fnematov\ScrambleLaravelData\Infer\Services\TemplateTypesSolver;
use Fnematov\ScrambleLaravelData\Scramble;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralIntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\MethodCallReferenceType;

it('adds context type to callable arguments if needed for primitive parameters (foo_TemplateTypesSolverTest)', function (string $expression, string $expectedType) {
    $argumentType = (new TemplateTypesSolver)->addContextTypesToTypelessParametersOfCallableArgument(
        argument: getStatementType($expression),
        nameOrPosition: 0,
        definition: (new FunctionLikeReflectionDefinitionBuilder('foo_TemplateTypesSolverTest', new \ReflectionFunction('Fnematov\ScrambleLaravelData\Tests\Infer\Services\foo_TemplateTypesSolverTest')))->build(),
        templates: [],
    );

    expect($argumentType->toString())->toBe($expectedType);
})->with([
    ['fn ($arg) => $arg', '(string): string'],
    ['fn (int $arg) => $arg', '(int): int'],
    ['fn (int $arg) => 42', '(int): int(42)'],
]);
/**
 * @param  callable(string): string  $p
 */
function foo_TemplateTypesSolverTest($p) {}

it('adds context type to callable arguments if needed for union nullable parameters (fooNullable_TemplateTypesSolverTest)', function (string $expression, string $expectedType) {
    $argumentType = (new TemplateTypesSolver)->addContextTypesToTypelessParametersOfCallableArgument(
        argument: getStatementType($expression),
        nameOrPosition: 0,
        definition: (new FunctionLikeReflectionDefinitionBuilder('fooNullable_TemplateTypesSolverTest', new \ReflectionFunction('Fnematov\ScrambleLaravelData\Tests\Infer\Services\fooNullable_TemplateTypesSolverTest')))->build(),
        templates: [],
    );

    expect($argumentType->toString())->toBe($expectedType);
})->with([
    ['fn ($arg) => $arg', '(string): string'],
    ['fn (int $arg) => $arg', '(int): int'],
    ['fn (int $arg) => 42', '(int): int(42)'],
]);
/**
 * @param  null|(callable(string): string)  $p
 */
function fooNullable_TemplateTypesSolverTest($p) {}

it('accepts this parameter', function () {
    Scramble::infer()
        ->configure()
        ->buildDefinitionsUsingReflectionFor([
            Foo_TemplateTypesSolverTest::class,
        ]);

    $type = new Generic(Foo_TemplateTypesSolverTest::class, [new LiteralIntegerType(42)]);

    $callCallbackType = ReferenceTypeResolver::getInstance()
        ->resolve(
            new GlobalScope,
            new MethodCallReferenceType($type, 'callCallback', [
                getStatementType('fn ($d) => $d->getT()')->getOriginal(),
            ])
        );

    expect($callCallbackType->toString())->toBe('int(42)');
});
/**
 * @template T
 */
class Foo_TemplateTypesSolverTest
{
    /**
     * @return T
     */
    public function getT() {}

    /**
     * @template TData
     *
     * @param  callable($this): TData  $cb
     * @return TData
     */
    public function callCallback($cb) {}
}
