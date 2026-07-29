<?php

namespace Fnematov\ScrambleLaravelData\Tests\Infer\DefinitionBuilders;

use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition;
use Fnematov\ScrambleLaravelData\Infer\Definition\FunctionLikeDefinition;
use Fnematov\ScrambleLaravelData\Infer\DefinitionBuilders\FunctionLikeAstDefinitionBuilder;
use Fnematov\ScrambleLaravelData\Infer\Reflector\MethodReflector;
use Fnematov\ScrambleLaravelData\Infer\Scope\Index;
use Fnematov\ScrambleLaravelData\Infer\Services\FileNameResolver;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\TemplateType;
use Illuminate\Support\Collection;

function buildAstFunctionDefinition(MethodReflector $reflector, ?ClassDefinition $classDefinition = null): FunctionLikeDefinition
{
    return (new FunctionLikeAstDefinitionBuilder(
        $reflector->name,
        $reflector->getAstNode(),
        app(Index::class),
        new FileNameResolver($reflector->getClassReflector()->getNameContext()),
        $classDefinition
    ))->build();
}

test('respects scramble-return primitive annotation', function () {
    $definition = buildAstFunctionDefinition(
        MethodReflector::make(Foo_FunctionLikeAstDefinitionBuilderTest::class, 'foo'),
    );

    expect($definition->type->returnType->toString())->toBe('int');
});

test('respects scramble-return generic annotation', function () {
    $definition = buildAstFunctionDefinition(
        MethodReflector::make(Foo_FunctionLikeAstDefinitionBuilderTest::class, 'bar'),
    );

    expect($definition->type->returnType->toString())->toBe('Illuminate\Support\Collection<int, string>');
});

test('allow templates in scramble-return annotation', function () {
    $definition = buildAstFunctionDefinition(
        MethodReflector::make(Bar_FunctionLikeAstDefinitionBuilderTest::class, 'templated'),
        new ClassDefinition(Bar_FunctionLikeAstDefinitionBuilderTest::class, [new TemplateType('TFoo')])
    );

    expect($rt = $definition->type->returnType)->toBeInstanceOf(Generic::class)
        ->and($rt->name)->toBe(Collection::class)
        ->and($t = $rt->templateTypes[1])->toBeInstanceOf(TemplateType::class)
        ->and($t->name)->toBe('TFoo');
});

class Foo_FunctionLikeAstDefinitionBuilderTest
{
    /**
     * @scramble-return int
     */
    public function foo() {}

    /**
     * @scramble-return \Illuminate\Support\Collection<int, string>
     */
    public function bar() {}

    /**
     * @scramble-return \Illuminate\Support\Collection<int, TNonExisting>
     */
    public function fail() {}
}

class Bar_FunctionLikeAstDefinitionBuilderTest
{
    /**
     * @scramble-return \Illuminate\Support\Collection<int, TFoo>
     */
    public function templated() {}
}
